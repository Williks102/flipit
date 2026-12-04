<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Item;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'sk_test_secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.paystack.secret_key' => self::SECRET,
            'services.paystack.base_url' => 'https://api.paystack.co',
            'flipit.delivery_fee' => 0,
        ]);
    }

    private function fakePaystackOk(): void
    {
        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => ['authorization_url' => 'https://checkout.paystack.com/abc', 'access_code' => 'abc', 'reference' => 'ref'],
            ]),
            'api.paystack.co/refund' => Http::response(['status' => true, 'data' => ['status' => 'pending']]),
        ]);
    }

    private function item(array $attrs = []): Item
    {
        return Item::factory()->create(array_merge(['price' => 10000], $attrs));
    }

    private function pendingOrder(Item $item, User $buyer, array $attrs = []): Order
    {
        return Order::create(array_merge([
            'item_id' => $item->id, 'buyer_id' => $buyer->id, 'seller_id' => $item->seller_id,
            'item_price' => 10000, 'buyer_protection_fee' => 800, 'delivery_fee' => 0, 'total_paid' => 10800,
            'status' => 'pending_payment', 'delivery_pin' => '4821', 'paystack_reference' => 'flip-'.fake()->unique()->lexify('????????'),
        ], $attrs));
    }

    /** Envoie un webhook signé comme Paystack le ferait. */
    private function webhook(array $payload, ?string $signature = null)
    {
        $body = json_encode($payload);

        return $this->call('POST', '/api/webhooks/paystack', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $signature ?? hash_hmac('sha512', $body, self::SECRET),
        ], $body);
    }

    private function chargeSuccess(Order $order, array $override = []): array
    {
        return [
            'event' => 'charge.success',
            'data' => array_merge(['reference' => $order->paystack_reference, 'amount' => 1080000, 'currency' => 'XOF'], $override),
        ];
    }

    private function paidOrder(Item $item, User $buyer): Order
    {
        $order = $this->pendingOrder($item, $buyer);
        $this->webhook($this->chargeSuccess($order))->assertOk();

        return $order->fresh();
    }

    // ---------- Checkout ----------

    public function test_checkout_requires_authentication(): void
    {
        $this->postJson('/api/orders/checkout', [])->assertUnauthorized();
    }

    public function test_checkout_creates_pending_order_with_buyer_protection_fees(): void
    {
        $this->fakePaystackOk();
        $buyer = User::factory()->create();
        $item = $this->item();

        $response = $this->actingAs($buyer)->postJson('/api/orders/checkout', ['item_id' => $item->id])
            ->assertCreated()
            ->assertJsonPath('authorization_url', 'https://checkout.paystack.com/abc')
            ->assertJsonPath('data.status', 'pending_payment')
            ->assertJsonPath('data.role', 'buyer');

        // 10 000 + (5 % = 500 + 300 fixes) = 10 800
        $order = Order::first();
        $this->assertSame('10000.00', $order->item_price);
        $this->assertSame('800.00', $order->buyer_protection_fee);
        $this->assertSame('10800.00', $order->total_paid);
        $this->assertMatchesRegularExpression('/^\d{4}$/', $response->json('data.delivery_pin'));
        $this->assertSame($order->paystack_reference, $response->json('reference'));

        // article non réservé tant que le paiement n'est pas confirmé
        $this->assertSame('available', $item->fresh()->status);

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/transaction/initialize')
            && $r['amount'] === 1080000
            && $r['currency'] === 'XOF'
            && $r['email'] === $buyer->email
            && $r['reference'] === $order->paystack_reference
            && $r->hasHeader('Authorization', 'Bearer '.self::SECRET));
    }

    public function test_checkout_ignores_client_supplied_prices(): void
    {
        $this->fakePaystackOk();
        $buyer = User::factory()->create();
        $item = $this->item();

        $this->actingAs($buyer)->postJson('/api/orders/checkout', [
            'item_id' => $item->id, 'item_price' => 1, 'total_paid' => 1, 'delivery_fee' => 0, 'buyer_protection_fee' => 0,
        ])->assertCreated();

        $this->assertSame('10800.00', Order::first()->total_paid);
    }

    public function test_checkout_uses_accepted_offer_price(): void
    {
        $this->fakePaystackOk();
        $buyer = User::factory()->create();
        $item = $this->item();
        $conversation = Conversation::create(['item_id' => $item->id, 'buyer_id' => $buyer->id, 'seller_id' => $item->seller_id]);
        $conversation->messages()->create(['sender_id' => $buyer->id, 'type' => 'offer', 'offer_amount' => 7000, 'offer_status' => 'accepted']);

        $this->actingAs($buyer)->postJson('/api/orders/checkout', ['item_id' => $item->id])->assertCreated();

        // 7 000 + (350 + 300) = 7 650
        $order = Order::first();
        $this->assertSame('7000.00', $order->item_price);
        $this->assertSame('7650.00', $order->total_paid);
    }

    public function test_checkout_uses_the_price_of_a_sellers_offer_accepted_by_the_buyer(): void
    {
        $this->fakePaystackOk();
        $buyer = User::factory()->create();
        $item = $this->item();
        $conversation = Conversation::create(['item_id' => $item->id, 'buyer_id' => $buyer->id, 'seller_id' => $item->seller_id, 'last_message_at' => now()]);
        $conversation->messages()->create(['sender_id' => $item->seller_id, 'type' => 'offer', 'offer_amount' => 8500, 'offer_status' => 'accepted']);

        $this->actingAs($buyer)->getJson('/api/orders/quote?item_id='.$item->id)
            ->assertOk()->assertJsonPath('data.negotiated', true)->assertJsonPath('data.item_price', 8500);
    }

    public function test_pending_or_rejected_offers_do_not_change_the_price(): void
    {
        $this->fakePaystackOk();
        $buyer = User::factory()->create();
        $item = $this->item();
        $conversation = Conversation::create(['item_id' => $item->id, 'buyer_id' => $buyer->id, 'seller_id' => $item->seller_id]);
        $conversation->messages()->create(['sender_id' => $buyer->id, 'type' => 'offer', 'offer_amount' => 5000, 'offer_status' => 'pending']);
        $conversation->messages()->create(['sender_id' => $buyer->id, 'type' => 'offer', 'offer_amount' => 6000, 'offer_status' => 'rejected']);

        $this->actingAs($buyer)->postJson('/api/orders/checkout', ['item_id' => $item->id])->assertCreated();

        $this->assertSame('10000.00', Order::first()->item_price);
    }

    public function test_another_buyers_accepted_offer_does_not_apply(): void
    {
        $this->fakePaystackOk();
        $buyer = User::factory()->create();
        $other = User::factory()->create();
        $item = $this->item();
        $conversation = Conversation::create(['item_id' => $item->id, 'buyer_id' => $other->id, 'seller_id' => $item->seller_id]);
        $conversation->messages()->create(['sender_id' => $other->id, 'type' => 'offer', 'offer_amount' => 3000, 'offer_status' => 'accepted']);

        $this->actingAs($buyer)->postJson('/api/orders/checkout', ['item_id' => $item->id])->assertCreated();

        $this->assertSame('10000.00', Order::first()->item_price);
    }

    public function test_checkout_refuses_own_or_unavailable_items(): void
    {
        $this->fakePaystackOk();
        $buyer = User::factory()->create();

        $own = $this->item(['seller_id' => $buyer->id]);
        $reserved = $this->item(['status' => 'reserved']);
        $sold = $this->item(['status' => 'sold']);

        $this->actingAs($buyer)->postJson('/api/orders/checkout', ['item_id' => $own->id])->assertUnprocessable();
        $this->actingAs($buyer)->postJson('/api/orders/checkout', ['item_id' => $reserved->id])->assertStatus(409);
        $this->actingAs($buyer)->postJson('/api/orders/checkout', ['item_id' => $sold->id])->assertStatus(409);
        $this->actingAs($buyer)->postJson('/api/orders/checkout', ['item_id' => 'x'])->assertUnprocessable();

        $this->assertDatabaseCount('orders', 0);
        Http::assertNothingSent();
    }

    public function test_checkout_keeps_a_cancelled_order_when_paystack_fails(): void
    {
        Http::fake(['api.paystack.co/*' => Http::response(['status' => false, 'message' => 'Invalid key'], 401)]);
        $buyer = User::factory()->create();
        $item = $this->item();

        $this->actingAs($buyer)->postJson('/api/orders/checkout', ['item_id' => $item->id])->assertStatus(502);

        // La commande est conservée (annulée) : Paystack a pu créer la transaction même si sa réponse s'est perdue
        $this->assertDatabaseCount('orders', 1);
        $this->assertSame('cancelled', Order::first()->status);
        $this->assertSame('available', $item->fresh()->status);
        // et elle n'apparaît dans la liste de personne
        $this->assertCount(0, $this->actingAs($buyer)->getJson('/api/orders')->json('data'));
    }

    public function test_checkout_fails_cleanly_when_paystack_is_not_configured(): void
    {
        config(['services.paystack.secret_key' => null]);
        $buyer = User::factory()->create();

        $this->actingAs($buyer)->postJson('/api/orders/checkout', ['item_id' => $this->item()->id])->assertStatus(502);
        $this->assertSame('cancelled', Order::first()->status);
    }

    // ---------- Webhook ----------

    public function test_webhook_rejects_missing_or_invalid_signature(): void
    {
        $order = $this->pendingOrder($this->item(), User::factory()->create());
        $payload = $this->chargeSuccess($order);

        $this->postJson('/api/webhooks/paystack', $payload)->assertUnauthorized();
        $this->webhook($payload, 'abc123')->assertUnauthorized();
        $this->webhook($payload, hash_hmac('sha512', json_encode($payload), 'mauvaise-cle'))->assertUnauthorized();

        $this->assertSame('pending_payment', $order->fresh()->status);
    }

    public function test_webhook_rejects_signature_of_a_different_body(): void
    {
        $order = $this->pendingOrder($this->item(), User::factory()->create());
        $payload = $this->chargeSuccess($order);
        $signatureOfOtherBody = hash_hmac('sha512', json_encode(['event' => 'autre']), self::SECRET);

        $this->webhook($payload, $signatureOfOtherBody)->assertUnauthorized();
        $this->assertSame('pending_payment', $order->fresh()->status);
    }

    public function test_webhook_is_refused_when_no_secret_is_configured(): void
    {
        config(['services.paystack.secret_key' => null]);
        $order = $this->pendingOrder($this->item(), User::factory()->create());

        $this->webhook($this->chargeSuccess($order), hash_hmac('sha512', json_encode($this->chargeSuccess($order)), ''))->assertUnauthorized();
        $this->assertSame('pending_payment', $order->fresh()->status);
    }

    public function test_charge_success_puts_funds_in_escrow_and_reserves_the_item(): void
    {
        $buyer = User::factory()->create();
        $item = $this->item();
        $order = $this->pendingOrder($item, $buyer);

        $this->webhook($this->chargeSuccess($order))->assertOk();

        $this->assertSame('paid_in_escrow', $order->fresh()->status);
        $this->assertSame('reserved', $item->fresh()->status);
        $this->assertDatabaseHas('messages', ['type' => 'system', 'conversation_id' => Conversation::first()->id]);

        // plus dans le feed d'un autre acheteur
        $ids = collect($this->actingAs(User::factory()->create())->getJson('/api/feed')->json('data'))->pluck('id')->all();
        $this->assertNotContains($item->id, $ids);
    }

    public function test_replayed_webhook_is_idempotent(): void
    {
        $buyer = User::factory()->create();
        $item = $this->item();
        $order = $this->pendingOrder($item, $buyer);

        $this->webhook($this->chargeSuccess($order))->assertOk();
        $this->webhook($this->chargeSuccess($order))->assertOk();
        $this->webhook($this->chargeSuccess($order))->assertOk();

        $this->assertSame('paid_in_escrow', $order->fresh()->status);
        $this->assertDatabaseCount('messages', 1);
    }

    public function test_webhook_with_wrong_amount_or_currency_refunds_instead_of_validating_the_order(): void
    {
        $this->fakePaystackOk();

        foreach (['amount' => 100, 'currency' => 'NGN'] as $field => $wrong) {
            $item = $this->item();
            $order = $this->pendingOrder($item, User::factory()->create());

            $this->webhook($this->chargeSuccess($order, [$field => $wrong]))->assertOk();

            // Ni réservée ni validée, et surtout pas oubliée : l'acheteur est remboursé
            $this->assertSame('refunded', $order->fresh()->status);
            $this->assertSame('amount_mismatch', $order->fresh()->resolution_note);
            $this->assertSame('available', $item->fresh()->status);
            Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/refund') && $r['transaction'] === $order->paystack_reference);
        }
    }

    public function test_other_events_and_unknown_references_are_acknowledged_without_effect(): void
    {
        $order = $this->pendingOrder($this->item(), User::factory()->create());

        $this->webhook(['event' => 'charge.failed', 'data' => ['reference' => $order->paystack_reference]])->assertOk();
        $this->webhook(['event' => 'charge.success', 'data' => ['reference' => 'inconnue', 'amount' => 1, 'currency' => 'XOF']])->assertOk();

        $this->assertSame('pending_payment', $order->fresh()->status);
    }

    public function test_second_buyer_paying_for_the_same_item_is_refunded(): void
    {
        $this->fakePaystackOk();
        $item = $this->item();
        $first = $this->pendingOrder($item, User::factory()->create());
        $second = $this->pendingOrder($item, User::factory()->create());

        $this->webhook($this->chargeSuccess($first))->assertOk();
        $this->webhook($this->chargeSuccess($second))->assertOk();

        $this->assertSame('paid_in_escrow', $first->fresh()->status);
        $this->assertSame('refunded', $second->fresh()->status);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/refund') && $r['transaction'] === $second->paystack_reference);
        Http::assertSentCount(1);
    }

    public function test_failed_refund_returns_500_so_paystack_retries(): void
    {
        Http::fake(['api.paystack.co/refund' => Http::response(['status' => false, 'message' => 'down'], 500)]);
        $item = $this->item();
        $first = $this->pendingOrder($item, User::factory()->create());
        $second = $this->pendingOrder($item, User::factory()->create());

        $this->webhook($this->chargeSuccess($first))->assertOk();
        $this->webhook($this->chargeSuccess($second))->assertStatus(500);

        $this->assertSame('pending_payment', $second->fresh()->status);
    }

    // ---------- Confirmation de livraison ----------

    public function test_seller_confirms_delivery_with_pin_and_receives_funds(): void
    {
        $buyer = User::factory()->create();
        $item = $this->item();
        $order = $this->paidOrder($item, $buyer);
        $seller = User::find($item->seller_id);

        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => '4821'])
            ->assertOk()->assertJsonPath('data.status', 'completed');

        $this->assertSame('sold', $item->fresh()->status);
        $this->assertNotNull($order->fresh()->completed_at);
        // le vendeur touche le prix de l'article, pas les frais de protection acheteur
        $this->assertSame('10000.00', $seller->fresh()->wallet_balance);
    }

    public function test_confirm_delivery_cannot_be_replayed_to_credit_twice(): void
    {
        $item = $this->item();
        $order = $this->paidOrder($item, User::factory()->create());
        $seller = User::find($item->seller_id);

        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => '4821'])->assertOk();
        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => '4821'])->assertUnprocessable();

        $this->assertSame('10000.00', $seller->fresh()->wallet_balance);
    }

    public function test_wrong_pin_is_refused_and_credits_nothing(): void
    {
        $item = $this->item();
        $order = $this->paidOrder($item, User::factory()->create());
        $seller = User::find($item->seller_id);

        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => '0000'])
            ->assertUnprocessable()->assertJsonPath('remaining_attempts', 4);

        $this->assertSame('paid_in_escrow', $order->fresh()->status);
        $this->assertSame('0.00', $seller->fresh()->wallet_balance);
    }

    public function test_pin_is_locked_after_too_many_wrong_attempts(): void
    {
        $item = $this->item();
        $order = $this->paidOrder($item, User::factory()->create());
        $seller = User::find($item->seller_id);

        foreach (['1111', '2222', '3333', '4444', '5555'] as $wrong) {
            $this->actingAs($seller)->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => $wrong])->assertUnprocessable();
        }

        // même le bon code est refusé une fois bloqué : impossible de forcer les 10 000 combinaisons
        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => '4821'])->assertStatus(429);
        $this->assertSame('paid_in_escrow', $order->fresh()->status);
        $this->assertSame('0.00', $seller->fresh()->wallet_balance);
    }

    public function test_only_the_seller_can_confirm_and_only_paid_orders(): void
    {
        $buyer = User::factory()->create();
        $item = $this->item();
        $order = $this->paidOrder($item, $buyer);

        $this->actingAs($buyer)->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => '4821'])->assertForbidden();
        $this->actingAs(User::factory()->create())->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => '4821'])->assertForbidden();

        $unpaid = $this->pendingOrder($this->item(), $buyer);
        $this->actingAs(User::find($unpaid->seller_id))->postJson("/api/orders/{$unpaid->id}/confirm-delivery", ['pin' => '4821'])
            ->assertUnprocessable();

        $this->actingAs(User::find($item->seller_id))->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => '12'])
            ->assertUnprocessable()->assertJsonValidationErrors(['pin']);
    }

    // ---------- Consultation ----------

    public function test_pin_is_only_visible_to_the_buyer(): void
    {
        $buyer = User::factory()->create();
        $item = $this->item();
        $order = $this->paidOrder($item, $buyer);

        $this->actingAs($buyer)->getJson("/api/orders/{$order->id}")->assertOk()->assertJsonPath('data.delivery_pin', '4821');

        $asSeller = $this->actingAs(User::find($item->seller_id))->getJson("/api/orders/{$order->id}")->assertOk();
        $this->assertNull($asSeller->json('data.delivery_pin'));
        $this->assertNull($asSeller->json('data.paystack_reference'));

        $this->actingAs(User::factory()->create())->getJson("/api/orders/{$order->id}")->assertForbidden();
    }

    public function test_order_lists_per_role_hide_unpaid_orders_from_sellers(): void
    {
        $buyer = User::factory()->create();
        $item = $this->item();
        $seller = User::find($item->seller_id);
        $this->pendingOrder($item, $buyer);

        $this->assertCount(1, $this->actingAs($buyer)->getJson('/api/orders')->json('data'));
        $this->assertCount(0, $this->actingAs($seller)->getJson('/api/orders')->json('data'));

        $this->webhook($this->chargeSuccess(Order::first()))->assertOk();

        $this->assertCount(1, $this->actingAs($seller)->getJson('/api/orders?role=seller')->json('data'));
        $this->assertCount(0, $this->actingAs($seller)->getJson('/api/orders?role=buyer')->json('data'));
    }

    // ---------- Aperçu du prix, contrepartie, page de retour ----------

    public function test_quote_requires_authentication(): void
    {
        $this->getJson('/api/orders/quote?item_id='.$this->item()->id)->assertUnauthorized();
    }

    public function test_quote_returns_the_amounts_without_creating_an_order(): void
    {
        $buyer = User::factory()->create();
        $item = $this->item();

        $this->actingAs($buyer)->getJson("/api/orders/quote?item_id={$item->id}")
            ->assertOk()
            ->assertJsonPath('data.item_price', 10000)
            ->assertJsonPath('data.buyer_protection_fee', 800)
            ->assertJsonPath('data.delivery_fee', 0)
            ->assertJsonPath('data.total', 10800)
            ->assertJsonPath('data.currency', 'XOF')
            ->assertJsonPath('data.negotiated', false)
            ->assertJsonPath('data.list_price', 10000);

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame('available', $item->fresh()->status);
    }

    public function test_quote_uses_the_accepted_offer_and_matches_what_checkout_charges(): void
    {
        $this->fakePaystackOk();
        $buyer = User::factory()->create();
        $item = $this->item();
        $conversation = Conversation::create(['item_id' => $item->id, 'buyer_id' => $buyer->id, 'seller_id' => $item->seller_id]);
        $conversation->messages()->create(['sender_id' => $buyer->id, 'type' => 'offer', 'offer_amount' => 7000, 'offer_status' => 'accepted']);

        $quote = $this->actingAs($buyer)->getJson("/api/orders/quote?item_id={$item->id}")
            ->assertOk()->assertJsonPath('data.negotiated', true)->assertJsonPath('data.item_price', 7000)
            ->assertJsonPath('data.list_price', 10000)->json('data');

        $this->actingAs($buyer)->postJson('/api/orders/checkout', ['item_id' => $item->id])->assertCreated();

        // Ce que l'acheteur a vu = ce qui est facturé
        $order = Order::first();
        $this->assertSame((float) $quote['item_price'], (float) $order->item_price);
        $this->assertSame((float) $quote['buyer_protection_fee'], (float) $order->buyer_protection_fee);
        $this->assertSame((float) $quote['total'], (float) $order->total_paid);
    }

    public function test_quote_refuses_own_or_unavailable_items(): void
    {
        $buyer = User::factory()->create();
        $own = $this->item(['seller_id' => $buyer->id]);
        $sold = $this->item(['status' => 'sold']);

        $this->actingAs($buyer)->getJson("/api/orders/quote?item_id={$own->id}")->assertUnprocessable();
        $this->actingAs($buyer)->getJson("/api/orders/quote?item_id={$sold->id}")->assertStatus(409);
        $this->actingAs($buyer)->getJson('/api/orders/quote?item_id=pas-un-uuid')->assertUnprocessable();
    }

    public function test_orders_expose_the_other_party_but_never_contact_details(): void
    {
        $this->fakePaystackOk();
        $buyer = User::factory()->create(['full_name' => 'Awa Koné']);
        $item = $this->item();
        $seller = User::find($item->seller_id);
        $seller->update(['full_name' => 'Kouamé Yao']);

        $asBuyer = $this->actingAs($buyer)->postJson('/api/orders/checkout', ['item_id' => $item->id])->assertCreated();
        $this->assertSame('Kouamé Yao', $asBuyer->json('data.counterpart.full_name'));

        $order = Order::first();
        $this->webhook($this->chargeSuccess($order))->assertOk();

        $asSeller = $this->actingAs($seller)->getJson("/api/orders/{$order->id}")->assertOk();
        $this->assertSame('Awa Koné', $asSeller->json('data.counterpart.full_name'));
        $this->assertArrayNotHasKey('email', $asSeller->json('data.counterpart'));
        $this->assertArrayNotHasKey('phone', $asSeller->json('data.counterpart'));
    }

    public function test_paystack_is_given_a_callback_url_to_our_return_page(): void
    {
        $this->fakePaystackOk();
        config(['services.paystack.callback_url' => null]);

        $this->actingAs(User::factory()->create())->postJson('/api/orders/checkout', ['item_id' => $this->item()->id])->assertCreated();

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/transaction/initialize')
            && str_ends_with($r['callback_url'], '/payment/return'));
    }

    public function test_payment_return_page_is_public_and_in_french(): void
    {
        $this->get('/payment/return')->assertOk()->assertSee('Retournez dans l’application', false)->assertSee('flipit://orders', false);
    }

    // ---------- Revue de code : paiements sans commande ----------

    private function refundsSent(): int
    {
        return Http::recorded(fn (HttpRequest $r) => str_ends_with($r->url(), '/refund'))->count();
    }

    public function test_payment_for_an_unknown_flipit_reference_is_refunded_not_ignored(): void
    {
        $this->fakePaystackOk();

        $this->webhook(['event' => 'charge.success', 'data' => ['reference' => 'flip-reponse-perdue', 'amount' => 1080000, 'currency' => 'XOF']])->assertOk();

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/refund') && $r['transaction'] === 'flip-reponse-perdue');
    }

    public function test_payment_with_a_foreign_reference_is_never_refunded(): void
    {
        $this->fakePaystackOk();

        // un autre usage du même compte Paystack : on ne touche pas à ce paiement
        $this->webhook(['event' => 'charge.success', 'data' => ['reference' => 'autre-boutique-42', 'amount' => 500000, 'currency' => 'XOF']])->assertOk();

        $this->assertSame(0, $this->refundsSent());
    }

    public function test_paying_an_abandoned_order_refunds_the_buyer(): void
    {
        $this->fakePaystackOk();
        $item = $this->item();
        $order = $this->pendingOrder($item, User::factory()->create(), ['status' => 'cancelled']);

        $this->webhook($this->chargeSuccess($order))->assertOk();

        $this->assertSame('refunded', $order->fresh()->status);
        $this->assertSame('paid_after_cancellation', $order->fresh()->resolution_note);
        $this->assertSame('available', $item->fresh()->status);
        $this->assertSame(1, $this->refundsSent());
    }

    public function test_refund_is_not_repeated_when_the_webhook_is_replayed(): void
    {
        $this->fakePaystackOk();
        $order = $this->pendingOrder($this->item(), User::factory()->create(), ['status' => 'cancelled']);

        $this->webhook($this->chargeSuccess($order))->assertOk();
        $this->webhook($this->chargeSuccess($order))->assertOk();
        $this->webhook($this->chargeSuccess($order))->assertOk();

        $this->assertSame(1, $this->refundsSent());
    }

    // ---------- Revue de code : PIN ----------

    public function test_wrong_pins_are_counted_in_the_database(): void
    {
        $item = $this->item();
        $order = $this->paidOrder($item, User::factory()->create());
        $seller = User::find($item->seller_id);

        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => '1111'])->assertUnprocessable();
        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => '2222'])->assertUnprocessable();

        $this->assertSame(2, Order::withoutGlobalScopes()->find($order->id)->pin_attempts);
    }

    public function test_pin_lock_survives_a_cache_reset_and_a_server_restart(): void
    {
        $item = $this->item();
        $order = $this->paidOrder($item, User::factory()->create());
        $seller = User::find($item->seller_id);

        foreach (['1111', '2222', '3333', '4444', '5555'] as $wrong) {
            $this->actingAs($seller)->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => $wrong])->assertUnprocessable();
        }

        // Un redémarrage de Render efface le cache (disque éphémère) : le blocage, lui, est dans la base
        \Illuminate\Support\Facades\Cache::flush();

        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => '4821'])
            ->assertStatus(429)->assertJsonStructure(['retry_after_minutes']);
        $this->assertSame('paid_in_escrow', $order->fresh()->status);
    }

    public function test_pin_lock_ends_after_the_lockout_delay(): void
    {
        $item = $this->item();
        $order = $this->paidOrder($item, User::factory()->create());
        $seller = User::find($item->seller_id);

        foreach (['1111', '2222', '3333', '4444', '5555'] as $wrong) {
            $this->actingAs($seller)->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => $wrong]);
        }
        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => '4821'])->assertStatus(429);

        $this->travel(config('flipit.pin_lockout_minutes') + 1)->minutes();

        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => '4821'])->assertOk();
        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_a_successful_pin_resets_the_failure_counter(): void
    {
        $item = $this->item();
        $order = $this->paidOrder($item, User::factory()->create());
        $seller = User::find($item->seller_id);

        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => '1111'])->assertUnprocessable();
        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => '4821'])->assertOk();

        $this->assertSame(0, $order->fresh()->pin_attempts);
    }

    // ---------- Revue de code : sortie du séquestre ----------

    public function test_seller_can_only_request_a_cancellation_and_nothing_is_refunded(): void
    {
        $this->fakePaystackOk();
        $item = $this->item();
        $order = $this->paidOrder($item, User::factory()->create());
        $seller = User::find($item->seller_id);

        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/cancel", ['reason' => "L'article est cassé"])
            ->assertOk()
            ->assertJsonPath('data.status', 'paid_in_escrow')
            ->assertJsonPath('data.cancellation_reason', "L'article est cassé");

        $this->assertSame(0, $this->refundsSent());
        $this->assertSame('reserved', $item->fresh()->status);
        $this->assertNotNull($order->fresh()->cancellation_requested_at);
        $this->assertDatabaseHas('messages', ['type' => 'system', 'content' => "Le vendeur demande l'annulation de la vente. Notre équipe examine la demande ; la remise est suspendue d'ici là."]);
    }

    public function test_a_cancellation_request_needs_a_reason_and_freezes_the_handover(): void
    {
        $this->fakePaystackOk();
        $item = $this->item();
        $order = $this->paidOrder($item, User::factory()->create());
        $seller = User::find($item->seller_id);

        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/cancel")->assertUnprocessable();
        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/cancel", ['reason' => 'Plus disponible'])->assertOk();
        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/cancel", ['reason' => 'Plus disponible'])->assertUnprocessable();

        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => '4821'])->assertUnprocessable();
        $this->assertSame('paid_in_escrow', $order->fresh()->status);
        $this->assertSame('0.00', $seller->fresh()->wallet_balance);
    }

    public function test_the_buyer_pin_is_hidden_once_handover_is_suspended_or_refunded(): void
    {
        $this->fakePaystackOk();
        $buyer = User::factory()->create();
        $item = $this->item();
        $order = $this->paidOrder($item, $buyer);
        $seller = User::find($item->seller_id);

        $this->actingAs($buyer)->getJson("/api/orders/{$order->id}")->assertJsonPath('data.delivery_pin', '4821');

        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/cancel", ['reason' => 'Plus disponible'])->assertOk();
        $this->actingAs($buyer)->getJson("/api/orders/{$order->id}")->assertJsonPath('data.delivery_pin', null);

        $order->update(['status' => 'disputed']);
        $this->actingAs($buyer)->getJson("/api/orders/{$order->id}")->assertJsonPath('data.delivery_pin', null);

        $order->update(['status' => 'refunded']);
        $this->actingAs($buyer)->getJson("/api/orders/{$order->id}")->assertJsonPath('data.delivery_pin', null);
    }

    public function test_only_the_seller_can_request_a_cancellation(): void
    {
        $this->fakePaystackOk();
        $buyer = User::factory()->create();
        $order = $this->paidOrder($this->item(), $buyer);

        $this->actingAs($buyer)->postJson("/api/orders/{$order->id}/cancel", ['reason' => 'Je change d\'avis'])->assertForbidden();
        $this->actingAs(User::factory()->create())->postJson("/api/orders/{$order->id}/cancel", ['reason' => 'Je change d\'avis'])->assertForbidden();
    }

    public function test_a_completed_order_cannot_be_cancelled(): void
    {
        $this->fakePaystackOk();
        $item = $this->item();
        $order = $this->paidOrder($item, User::factory()->create());
        $seller = User::find($item->seller_id);

        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => '4821'])->assertOk();
        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/cancel", ['reason' => 'Trop tard'])->assertUnprocessable();

        $this->assertSame('sold', $item->fresh()->status);
        $this->assertSame('10000.00', $seller->fresh()->wallet_balance);
    }

    public function test_a_dispute_suspends_the_handover(): void
    {
        $buyer = User::factory()->create();
        $item = $this->item();
        $order = $this->paidOrder($item, $buyer);
        $seller = User::find($item->seller_id);

        $this->actingAs($buyer)->postJson("/api/orders/{$order->id}/dispute", ['reason' => "L'article ne correspond pas aux photos."])
            ->assertOk()->assertJsonPath('data.status', 'disputed')->assertJsonPath('data.dispute_reason', "L'article ne correspond pas aux photos.");

        // la remise (donc la libération des fonds) est suspendue, même avec le bon PIN
        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/confirm-delivery", ['pin' => '4821'])->assertUnprocessable();
        $this->assertSame('reserved', $item->fresh()->status);
        $this->assertSame('0.00', $seller->fresh()->wallet_balance);
        $this->assertDatabaseHas('messages', ['type' => 'system', 'content' => "Un litige a été ouvert. Notre équipe examine la commande ; la remise est suspendue d'ici là."]);
    }

    public function test_the_seller_can_open_a_dispute_too_and_outsiders_cannot(): void
    {
        $item = $this->item();
        $order = $this->paidOrder($item, User::factory()->create());

        $this->actingAs(User::factory()->create())->postJson("/api/orders/{$order->id}/dispute", ['reason' => 'Je ne suis pas concerné ici'])->assertForbidden();
        $this->actingAs(User::find($item->seller_id))->postJson("/api/orders/{$order->id}/dispute", ['reason' => "L'acheteur ne se présente pas."])->assertOk();
    }

    public function test_a_dispute_needs_a_reason_and_a_pending_handover(): void
    {
        $buyer = User::factory()->create();
        $item = $this->item();
        $order = $this->paidOrder($item, $buyer);

        $this->actingAs($buyer)->postJson("/api/orders/{$order->id}/dispute", [])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->actingAs($buyer)->postJson("/api/orders/{$order->id}/dispute", ['reason' => 'court'])->assertUnprocessable();

        $pending = $this->pendingOrder($this->item(), $buyer);
        $this->actingAs($buyer)->postJson("/api/orders/{$pending->id}/dispute", ['reason' => 'Je conteste cette commande non payée'])->assertUnprocessable();
    }

    // ---------- Revue de code : validité du prix négocié ----------

    public function test_an_accepted_offer_is_only_honoured_for_a_limited_time(): void
    {
        $this->fakePaystackOk();
        $buyer = User::factory()->create();
        $item = $this->item();
        $conversation = Conversation::create(['item_id' => $item->id, 'buyer_id' => $buyer->id, 'seller_id' => $item->seller_id]);
        $offer = $conversation->messages()->create(['sender_id' => $buyer->id, 'type' => 'offer', 'offer_amount' => 5000, 'offer_status' => 'accepted']);

        // acceptée à l'instant : honorée
        $this->actingAs($buyer)->getJson("/api/orders/quote?item_id={$item->id}")->assertJsonPath('data.item_price', 5000)->assertJsonPath('data.negotiated', true);

        // acceptée il y a plus de 24 h : le prix affiché s'applique de nouveau
        \Illuminate\Support\Facades\DB::table('messages')->where('id', $offer->id)->update(['updated_at' => now()->subHours(25)]);

        $this->actingAs($buyer)->getJson("/api/orders/quote?item_id={$item->id}")->assertJsonPath('data.item_price', 10000)->assertJsonPath('data.negotiated', false);
        $this->actingAs($buyer)->postJson('/api/orders/checkout', ['item_id' => $item->id])->assertCreated();
        $this->assertSame('10000.00', Order::latest('created_at')->first()->item_price);
    }
}

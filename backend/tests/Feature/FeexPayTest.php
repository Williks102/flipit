<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Message;
use App\Models\Order;
use App\Models\User;
use App\Services\FeexPayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class FeexPayTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'fxp_whsec_test_secret';

    private const BASE = 'api-v2.feexpay.me';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.paystack.secret_key' => 'sk_test_secret',
            'services.feexpay.api_key' => 'fp_test_key',
            'services.feexpay.shop_id' => 'shop_123',
            'services.feexpay.base_url' => 'https://'.self::BASE,
            'services.feexpay.webhook_secret' => self::SECRET,
            'services.feexpay.webhook_secret_previous' => null,
            'flipit.payment_providers' => ['paystack', 'feexpay'],
            'flipit.delivery_fee' => 0,
        ]);
    }

    private function item(): Item
    {
        return Item::factory()->create(['price' => 10000]);
    }

    private function checkout(User $buyer, Item $item, array $extra = [])
    {
        return $this->actingAs($buyer)->postJson('/api/orders/checkout', array_merge([
            'item_id' => $item->id, 'provider' => 'feexpay', 'network' => 'mtn_ci', 'phone' => '07 07 00 00 01',
        ], $extra));
    }

    private function fakeRequestToPay(string $reference = 'fx-ref-1'): void
    {
        Http::fake([self::BASE.'/api/transactions/public/requesttopay/*' => Http::response(['reference' => $reference, 'status' => 'PENDING', 'message' => 'Accepted'])]);
    }

    private function feexpayOrder(Item $item, User $buyer, array $attrs = []): Order
    {
        return Order::create(array_merge([
            'item_id' => $item->id, 'buyer_id' => $buyer->id, 'seller_id' => $item->seller_id,
            'item_price' => 10000, 'buyer_protection_fee' => 800, 'delivery_fee' => 0, 'total_paid' => 10800,
            'status' => 'pending_payment', 'delivery_pin' => '4821', 'paystack_reference' => 'flip-'.Str::lower(Str::random(10)),
            'payment_provider' => 'feexpay', 'feexpay_reference' => 'fx-'.Str::random(8), 'payer_network' => 'mtn_ci', 'payer_phone' => '2250707000001',
        ], $attrs));
    }

    /** Webhook signé comme FeexPay le ferait. */
    private function webhook(array $payload, array $headers = [], ?string $deliveryId = null)
    {
        $body = json_encode($payload);
        $timestamp = (string) ($headers['timestamp'] ?? time());
        $deliveryId ??= (string) Str::uuid();
        $signature = $headers['signature'] ?? 'v1='.FeexPayService::signature($timestamp, $deliveryId, $body, $headers['secret'] ?? self::SECRET);

        return $this->call('POST', '/api/webhooks/feexpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_FEEXPAY_TIMESTAMP' => $timestamp,
            'HTTP_X_FEEXPAY_DELIVERY_ID' => $deliveryId,
            'HTTP_X_FEEXPAY_EVENT' => $headers['event'] ?? 'transaction.successful',
            'HTTP_X_FEEXPAY_SIGNATURE' => $signature,
        ], $body);
    }

    private function fakeStatus(string $reference, string $status, int $amount): void
    {
        Http::fake([self::BASE.'/api/transactions/public/single/status/'.$reference => Http::response(['reference' => $reference, 'status' => $status, 'amount' => $amount])]);
    }

    // ---------- Checkout ----------

    public function test_checkout_sends_a_push_payment_request_and_keeps_the_item_available(): void
    {
        $this->fakeRequestToPay('fx-ref-1');
        $buyer = User::factory()->create();
        $item = $this->item();

        $this->checkout($buyer, $item)
            ->assertCreated()
            ->assertJsonPath('provider', 'feexpay')
            ->assertJsonPath('authorization_url', null)
            ->assertJsonPath('payment.status', 'pending')
            ->assertJsonPath('payment.network_label', 'MTN MoMo')
            ->assertJsonPath('data.status', 'pending_payment');

        $order = Order::first();
        $this->assertSame('feexpay', $order->payment_provider);
        $this->assertSame('fx-ref-1', $order->feexpay_reference);
        $this->assertSame('2250707000001', $order->payer_phone);
        $this->assertSame('available', $item->fresh()->status);

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/api/transactions/public/requesttopay/mtn_ci')
            && $r['amount'] === 10800
            && $r['shop'] === 'shop_123'
            && $r['phoneNumber'] === '2250707000001'
            && preg_match('/^[A-Za-z0-9]{1,30}$/', $r['description']) === 1
            && $r->hasHeader('Authorization', 'Bearer fp_test_key'));
    }

    public function test_wave_and_orange_payments_send_return_urls_but_mtn_and_moov_do_not(): void
    {
        Http::fake([self::BASE.'/api/transactions/public/requesttopay/*' => fn () => Http::response(['reference' => (string) Str::uuid(), 'status' => 'PENDING'])]);
        $buyer = User::factory()->create();

        foreach (['wave_ci' => true, 'orange_ci' => true, 'mtn_ci' => false, 'moov_ci' => false] as $network => $expected) {
            $this->checkout($buyer, $this->item(), ['network' => $network])->assertCreated();

            Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), "/requesttopay/{$network}")
                && (isset($r['return_url']) && isset($r['cancel_url']) && str_starts_with($r['return_url'], 'http')) === $expected);
        }
    }

    public function test_the_buyer_phone_number_is_never_exposed(): void
    {
        $this->fakeRequestToPay();
        $buyer = User::factory()->create();

        $response = $this->checkout($buyer, $this->item())->assertCreated();

        $this->assertStringNotContainsString('2250707000001', $response->getContent());
    }

    public function test_checkout_rejects_invalid_phone_network_and_unavailable_provider(): void
    {
        $this->fakeRequestToPay();
        $buyer = User::factory()->create();
        $item = $this->item();

        $this->checkout($buyer, $item, ['phone' => '12345'])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->checkout($buyer, $item, ['network' => 'airtel'])->assertUnprocessable()->assertJsonValidationErrors('network');
        $this->checkout($buyer, $item, ['network' => null])->assertUnprocessable()->assertJsonValidationErrors('network');

        config(['services.feexpay.api_key' => null]);
        $this->checkout($buyer, $item)->assertUnprocessable();
        $this->assertSame(0, Order::count());
    }

    public function test_a_feexpay_outage_cancels_the_order_without_reserving_the_item(): void
    {
        Http::fake([self::BASE.'/*' => Http::response(['message' => 'down'], 500)]);
        $buyer = User::factory()->create();
        $item = $this->item();

        $this->checkout($buyer, $item)->assertStatus(502);

        $this->assertSame('cancelled', Order::first()->status);
        $this->assertSame('available', $item->fresh()->status);
    }

    public function test_the_logged_error_names_the_http_status(): void
    {
        Http::fake([self::BASE.'/*' => Http::response(['message' => 'Unauthorized'], 401)]);
        \Illuminate\Support\Facades\Log::spy();
        $buyer = User::factory()->create();

        $this->checkout($buyer, $this->item())->assertStatus(502);

        \Illuminate\Support\Facades\Log::shouldHaveReceived('error')
            ->withArgs(fn ($message, $context = []) => str_contains($context['error'] ?? '', 'HTTP 401') && str_contains($context['error'], 'Unauthorized'))
            ->once();
    }

    public function test_quote_lists_the_available_payment_methods(): void
    {
        $buyer = User::factory()->create();

        $methods = $this->actingAs($buyer)->getJson('/api/orders/quote?item_id='.$this->item()->id)->assertOk()->json('data.payment_methods');

        $this->assertSame(['paystack', 'feexpay'], array_column($methods, 'provider'));
        $this->assertSame(['mtn_ci', 'orange_ci', 'moov_ci', 'wave_ci'], array_column($methods[1]['networks'], 'value'));
    }

    // ---------- Signature ----------

    public function test_webhook_rejects_missing_wrong_and_stale_signatures(): void
    {
        $order = $this->feexpayOrder($this->item(), User::factory()->create());
        $payload = ['reference' => $order->feexpay_reference, 'status' => 'SUCCESSFUL', 'amount' => 10800];
        $this->fakeStatus($order->feexpay_reference, 'SUCCESSFUL', 10800);

        $this->webhook($payload, ['signature' => ''])->assertUnauthorized();
        $this->webhook($payload, ['secret' => 'autre-secret'])->assertUnauthorized();
        $this->webhook($payload, ['timestamp' => time() - 3600])->assertUnauthorized();

        $this->assertSame('pending_payment', $order->fresh()->status);
    }

    public function test_webhook_accepts_the_previous_secret_during_rotation_and_multiple_signatures(): void
    {
        config(['services.feexpay.webhook_secret_previous' => 'ancien-secret']);
        $order = $this->feexpayOrder($this->item(), User::factory()->create());
        $payload = ['reference' => $order->feexpay_reference, 'status' => 'SUCCESSFUL', 'amount' => 10800];
        $this->fakeStatus($order->feexpay_reference, 'SUCCESSFUL', 10800);

        $this->webhook($payload, ['secret' => 'ancien-secret'])->assertOk();
        $this->assertSame('paid_in_escrow', $order->fresh()->status);

        $this->assertTrue(FeexPayService::isValidSignature('{}', 'v1=bad,v1='.FeexPayService::signature('1', 'd', '{}', 's'), '1', 'd', ['s']));
        $this->assertFalse(FeexPayService::isValidSignature('{}', 'v1=bad', '1', 'd', ['s']));
        $this->assertFalse(FeexPayService::isValidSignature('{}', 'v1=x', '1', 'd', [null, '']));
    }

    // ---------- Confirmation du paiement ----------

    public function test_a_successful_payment_reserves_the_item_and_notifies_the_seller(): void
    {
        $item = $this->item();
        $order = $this->feexpayOrder($item, User::factory()->create());
        $this->fakeStatus($order->feexpay_reference, 'SUCCESSFUL', 10800);

        $this->webhook(['reference' => $order->feexpay_reference, 'status' => 'SUCCESSFUL', 'amount' => 10800])->assertOk();

        $this->assertSame('paid_in_escrow', $order->fresh()->status);
        $this->assertSame('reserved', $item->fresh()->status);
        $this->assertSame(1, Message::where('type', 'system')->count());
    }

    public function test_a_signed_webhook_cannot_confirm_a_payment_feexpay_does_not_confirm(): void
    {
        $item = $this->item();
        $order = $this->feexpayOrder($item, User::factory()->create());
        $this->fakeStatus($order->feexpay_reference, 'PENDING', 0);

        // le corps affirme la réussite, mais FeexPay dit « en attente » : rien ne change
        $this->webhook(['reference' => $order->feexpay_reference, 'status' => 'SUCCESSFUL', 'amount' => 10800])->assertOk();

        $this->assertSame('pending_payment', $order->fresh()->status);
        $this->assertSame('available', $item->fresh()->status);
    }

    public function test_a_replayed_delivery_is_applied_once(): void
    {
        $order = $this->feexpayOrder($this->item(), User::factory()->create());
        $this->fakeStatus($order->feexpay_reference, 'SUCCESSFUL', 10800);
        $payload = ['reference' => $order->feexpay_reference, 'status' => 'SUCCESSFUL', 'amount' => 10800];

        $this->webhook($payload, [], 'delivery-1')->assertOk()->assertJsonMissingPath('duplicate');
        $this->webhook($payload, [], 'delivery-1')->assertOk()->assertJsonPath('duplicate', true);

        $this->assertSame(1, Message::where('type', 'system')->count());
    }

    public function test_an_amount_mismatch_refunds_the_buyer_instead_of_reserving(): void
    {
        Http::fake([self::BASE.'/api/payouts/public/mtn_ci' => Http::response(['reference' => 'payout-1', 'status' => 'PENDING'])]);
        $item = $this->item();
        $order = $this->feexpayOrder($item, User::factory()->create());
        $this->fakeStatus($order->feexpay_reference, 'SUCCESSFUL', 100);

        $this->webhook(['reference' => $order->feexpay_reference, 'status' => 'SUCCESSFUL', 'amount' => 100])->assertOk();

        $order->refresh();
        $this->assertSame('refunded', $order->status);
        $this->assertSame('amount_mismatch', $order->resolution_note);
        $this->assertSame('payout-1', $order->refund_reference);
        $this->assertSame('available', $item->fresh()->status);
    }

    public function test_a_second_buyer_paying_the_same_item_is_refunded(): void
    {
        Http::fake([self::BASE.'/api/payouts/public/mtn_ci' => Http::response(['reference' => 'payout-2', 'status' => 'PENDING'])]);
        $item = $this->item();
        $first = $this->feexpayOrder($item, User::factory()->create());
        $second = $this->feexpayOrder($item, User::factory()->create());
        $this->fakeStatus($first->feexpay_reference, 'SUCCESSFUL', 10800);
        $this->fakeStatus($second->feexpay_reference, 'SUCCESSFUL', 10800);

        $this->webhook(['reference' => $first->feexpay_reference])->assertOk();
        $this->webhook(['reference' => $second->feexpay_reference])->assertOk();

        $this->assertSame('paid_in_escrow', $first->fresh()->status);
        $this->assertSame('refunded', $second->fresh()->status);
        $this->assertSame('duplicate_payment', $second->fresh()->resolution_note);
    }

    public function test_a_failed_payment_cancels_the_order_so_the_buyer_can_retry(): void
    {
        $item = $this->item();
        $order = $this->feexpayOrder($item, User::factory()->create());
        $this->fakeStatus($order->feexpay_reference, 'FAILED', 10800);

        $this->webhook(['reference' => $order->feexpay_reference], ['event' => 'transaction.failed'])->assertOk();

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('available', $item->fresh()->status);
    }

    public function test_feexpay_being_unreachable_asks_for_a_retry_and_keeps_the_delivery_unrecorded(): void
    {
        $order = $this->feexpayOrder($this->item(), User::factory()->create());
        Http::fake([self::BASE.'/api/transactions/public/single/status/*' => Http::sequence()
            ->push([], 500)
            ->push(['status' => 'SUCCESSFUL', 'amount' => 10800]),
        ]);
        $payload = ['reference' => $order->feexpay_reference];

        $this->webhook($payload, [], 'delivery-9')->assertStatus(503);
        $this->assertSame('pending_payment', $order->fresh()->status);

        // FeexPay rejoue le même envoi : cette fois la lecture du statut réussit
        $this->webhook($payload, [], 'delivery-9')->assertOk();
        $this->assertSame('paid_in_escrow', $order->fresh()->status);
    }

    public function test_an_unknown_reference_is_acknowledged_without_effect(): void
    {
        $this->webhook(['reference' => 'inconnue'])->assertOk();
    }

    public function test_the_buyer_polling_the_order_reconciles_a_lost_webhook(): void
    {
        $item = $this->item();
        $buyer = User::factory()->create();
        $order = $this->feexpayOrder($item, $buyer);
        $this->fakeStatus($order->feexpay_reference, 'SUCCESSFUL', 10800);

        $this->actingAs($buyer)->getJson("/api/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'paid_in_escrow');

        $this->assertSame('reserved', $item->fresh()->status);
    }

    // ---------- Remboursement ----------

    public function test_cancelling_a_feexpay_sale_refunds_by_transfer_to_the_paying_number(): void
    {
        Http::fake([self::BASE.'/api/payouts/public/orange_ci' => Http::response(['reference' => 'payout-3', 'status' => 'PENDING'])]);
        $item = $this->item();
        $order = $this->feexpayOrder($item, User::factory()->create(), [
            'status' => 'paid_in_escrow', 'payer_network' => 'orange_ci', 'payer_phone' => '2250707000009',
        ]);
        $item->update(['status' => 'reserved']);

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->postJson("/api/admin/orders/{$order->id}/refund", ['note' => 'Vendeur absent'])->assertOk();

        $order->refresh();
        $this->assertSame('refunded', $order->status);
        $this->assertSame('payout-3', $order->refund_reference);
        $this->assertSame('pending', $order->refund_status);
        $this->assertSame('available', $item->fresh()->status);

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/api/payouts/public/orange_ci')
            && $r['amount'] === 10800
            && $r['phoneNumber'] === '2250707000009'
            && $r['shop'] === 'shop_123'
            && $r['callback_info'] === ['order_id' => $order->id]);
    }

    public function test_a_refused_transfer_leaves_the_order_untouched(): void
    {
        Http::fake([self::BASE.'/api/payouts/*' => Http::response(['message' => 'Low Balance'], 400)]);
        $item = $this->item();
        $order = $this->feexpayOrder($item, User::factory()->create(), ['status' => 'paid_in_escrow']);
        $item->update(['status' => 'reserved']);

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->postJson("/api/admin/orders/{$order->id}/refund", ['note' => 'Vendeur absent'])->assertStatus(502);

        $this->assertSame('paid_in_escrow', $order->fresh()->status);
        $this->assertSame('reserved', $item->fresh()->status);
    }

    public function test_a_low_balance_refusal_logs_the_balance_seen_by_the_api(): void
    {
        Http::fake([
            self::BASE.'/api/payouts/*' => Http::response(['status' => 'FAILED', 'message' => 'Low Balance'], 400),
            self::BASE.'/api/balance/public/getByShop/*' => Http::response(['balance' => 2500, 'payoutBalance' => 0]),
        ]);
        \Illuminate\Support\Facades\Log::spy();
        $item = $this->item();
        $order = $this->feexpayOrder($item, User::factory()->create(), ['status' => 'paid_in_escrow']);
        $item->update(['status' => 'reserved']);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->postJson("/api/admin/orders/{$order->id}/refund", ['note' => 'Test solde'])->assertStatus(502);

        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $message === 'Remboursement FeexPay : solde insuffisant'
            && $context['requested_amount'] === 10800
            && str_contains($context['api_balance'], 'payoutBalance'))->once();
        $this->assertSame('paid_in_escrow', $order->fresh()->status);
    }

    public function test_the_transfer_outcome_is_recorded_from_payout_webhooks(): void
    {
        $order = $this->feexpayOrder($this->item(), User::factory()->create(), [
            'status' => 'refunded', 'refund_reference' => 'payout-5', 'refund_status' => 'pending',
        ]);

        $this->webhook(['reference' => 'payout-5', 'status' => 'FAILED'], ['event' => 'payout.failed'])->assertOk();
        $this->assertSame('failed', $order->fresh()->refund_status);

        $this->webhook(['reference' => 'payout-5', 'status' => 'SUCCESSFUL'], ['event' => 'payout.successful'])->assertOk();
        $this->assertSame('successful', $order->fresh()->refund_status);
    }

    public function test_phone_numbers_are_normalized_to_the_feexpay_format(): void
    {
        $this->assertSame('2250707000001', FeexPayService::normalizePhone('07 07 00 00 01'));
        $this->assertSame('2250707000001', FeexPayService::normalizePhone('+225 07 07 00 00 01'));
        $this->assertSame('2250707000001', FeexPayService::normalizePhone('2250707000001'));
        $this->assertNull(FeexPayService::normalizePhone('123'));
        $this->assertNull(FeexPayService::normalizePhone('0033612345678'));
    }
}

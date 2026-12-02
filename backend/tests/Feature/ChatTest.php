<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    private function setup2(): array
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $item = Item::factory()->create(['seller_id' => $seller->id, 'price' => 10000]);

        return [$seller, $buyer, $item];
    }

    private function open(User $buyer, Item $item): string
    {
        return $this->actingAs($buyer)->postJson('/api/conversations', ['item_id' => $item->id])->json('data.id');
    }

    public function test_chat_requires_authentication(): void
    {
        $this->postJson('/api/conversations', [])->assertUnauthorized();
        $this->getJson('/api/conversations')->assertUnauthorized();
    }

    public function test_buyer_opens_conversation_once_per_item(): void
    {
        [$seller, $buyer, $item] = $this->setup2();

        $first = $this->actingAs($buyer)->postJson('/api/conversations', ['item_id' => $item->id])
            ->assertCreated()->assertJsonPath('data.role', 'buyer')->assertJsonPath('data.other_user.id', $seller->id);
        $second = $this->actingAs($buyer)->postJson('/api/conversations', ['item_id' => $item->id])->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseCount('conversations', 1);
    }

    public function test_cannot_chat_about_own_item_or_unavailable_item(): void
    {
        [$seller, $buyer, $item] = $this->setup2();
        $sold = Item::factory()->create(['seller_id' => $seller->id, 'status' => 'sold']);

        $this->actingAs($seller)->postJson('/api/conversations', ['item_id' => $item->id])->assertUnprocessable();
        $this->actingAs($buyer)->postJson('/api/conversations', ['item_id' => $sold->id])->assertUnprocessable();
        $this->actingAs($buyer)->postJson('/api/conversations', ['item_id' => 'pas-un-uuid'])->assertUnprocessable();
    }

    public function test_participants_exchange_messages_and_outsiders_are_blocked(): void
    {
        [$seller, $buyer, $item] = $this->setup2();
        $outsider = User::factory()->create();
        $id = $this->open($buyer, $item);

        $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['content' => 'Bonjour, encore dispo ?'])
            ->assertCreated()->assertJsonPath('data.type', 'text')->assertJsonPath('data.sender_id', $buyer->id);
        $this->actingAs($seller)->postJson("/api/conversations/{$id}/messages", ['content' => 'Oui !'])->assertCreated();

        $list = $this->actingAs($seller)->getJson("/api/conversations/{$id}/messages")->assertOk()->json('data');
        $this->assertSame(['Bonjour, encore dispo ?', 'Oui !'], collect($list)->pluck('content')->all());

        $this->actingAs($outsider)->getJson("/api/conversations/{$id}/messages")->assertForbidden();
        $this->actingAs($outsider)->postJson("/api/conversations/{$id}/messages", ['content' => 'espion'])->assertForbidden();
        $this->assertDatabaseCount('messages', 2);
    }

    public function test_polling_with_since_returns_only_newer_messages(): void
    {
        [$seller, $buyer, $item] = $this->setup2();
        $id = $this->open($buyer, $item);

        $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['content' => 'un']);
        $this->travel(10)->seconds();
        $since = now()->toIso8601String();
        $this->travel(10)->seconds();
        $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['content' => 'deux']);

        $new = $this->actingAs($seller)->getJson("/api/conversations/{$id}/messages?".http_build_query(['since' => $since]))->json('data');

        $this->assertSame(['deux'], collect($new)->pluck('content')->all());
    }

    public function test_clients_cannot_post_system_messages_and_text_needs_content(): void
    {
        [, $buyer, $item] = $this->setup2();
        $id = $this->open($buyer, $item);

        $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['type' => 'system', 'content' => 'x'])
            ->assertUnprocessable()->assertJsonValidationErrors(['type']);
        $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['content' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors(['content']);
        $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['content' => 'x', 'offer_amount' => 5])
            ->assertUnprocessable()->assertJsonValidationErrors(['offer_amount']);
    }

    public function test_buyer_makes_offer_below_price_and_only_one_pending(): void
    {
        [$seller, $buyer, $item] = $this->setup2();
        $id = $this->open($buyer, $item);

        $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['type' => 'offer', 'offer_amount' => 7000])
            ->assertCreated()->assertJsonPath('data.offer_status', 'pending')->assertJsonPath('data.offer_amount', '7000.00');

        $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['type' => 'offer', 'offer_amount' => 8000])
            ->assertUnprocessable();
        $this->actingAs($seller)->postJson("/api/conversations/{$id}/messages", ['type' => 'offer', 'offer_amount' => 6000])
            ->assertForbidden();
    }

    public function test_offer_must_be_positive_and_below_price(): void
    {
        [, $buyer, $item] = $this->setup2();
        $id = $this->open($buyer, $item);

        foreach ([0, -5, 10000, 15000] as $amount) {
            $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['type' => 'offer', 'offer_amount' => $amount])
                ->assertUnprocessable();
        }
        $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['type' => 'offer'])
            ->assertUnprocessable()->assertJsonValidationErrors(['offer_amount']);
    }

    public function test_seller_accepts_or_rejects_offer_and_a_system_message_is_added(): void
    {
        [$seller, $buyer, $item] = $this->setup2();
        $id = $this->open($buyer, $item);
        $offer = $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['type' => 'offer', 'offer_amount' => 7000])
            ->json('data.id');

        $this->actingAs($buyer)->patchJson("/api/messages/{$offer}/offer", ['status' => 'accepted'])->assertForbidden();
        $this->actingAs($seller)->patchJson("/api/messages/{$offer}/offer", ['status' => 'maybe'])->assertUnprocessable();

        $this->actingAs($seller)->patchJson("/api/messages/{$offer}/offer", ['status' => 'accepted'])
            ->assertOk()->assertJsonPath('data.offer_status', 'accepted');

        $this->assertDatabaseHas('messages', ['conversation_id' => $id, 'type' => 'system', 'content' => 'Offre acceptée.']);

        // déjà traitée : plus modifiable
        $this->actingAs($seller)->patchJson("/api/messages/{$offer}/offer", ['status' => 'rejected'])->assertUnprocessable();
    }

    public function test_after_rejection_buyer_can_make_a_new_offer(): void
    {
        [$seller, $buyer, $item] = $this->setup2();
        $id = $this->open($buyer, $item);
        $offer = $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['type' => 'offer', 'offer_amount' => 5000])->json('data.id');
        $this->actingAs($seller)->patchJson("/api/messages/{$offer}/offer", ['status' => 'rejected'])->assertOk();

        $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['type' => 'offer', 'offer_amount' => 8000])->assertCreated();
    }

    public function test_offers_are_refused_once_item_is_no_longer_available(): void
    {
        [$seller, $buyer, $item] = $this->setup2();
        $id = $this->open($buyer, $item);
        $offer = $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['type' => 'offer', 'offer_amount' => 7000])->json('data.id');

        $item->update(['status' => 'reserved']);

        $this->actingAs($seller)->patchJson("/api/messages/{$offer}/offer", ['status' => 'accepted'])->assertUnprocessable();
    }

    public function test_conversation_list_shows_both_roles_with_last_message(): void
    {
        [$seller, $buyer, $item] = $this->setup2();
        $id = $this->open($buyer, $item);
        $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['content' => 'Salut']);

        $asSeller = $this->actingAs($seller)->getJson('/api/conversations')->assertOk()->json('data');
        $asBuyer = $this->actingAs($buyer)->getJson('/api/conversations')->json('data');

        $this->assertSame('seller', $asSeller[0]['role']);
        $this->assertSame($buyer->id, $asSeller[0]['other_user']['id']);
        $this->assertSame('Salut', $asSeller[0]['last_message']['content']);
        $this->assertSame('buyer', $asBuyer[0]['role']);
        $this->assertSame([], $this->actingAs(User::factory()->create())->getJson('/api/conversations')->json('data'));
    }

    public function test_show_returns_the_conversation_summary_to_participants_only(): void
    {
        [$seller, $buyer, $item] = $this->setup2();
        $outsider = User::factory()->create();
        $id = $this->open($buyer, $item);

        $this->actingAs($buyer)->getJson("/api/conversations/{$id}")
            ->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.role', 'buyer')
            ->assertJsonPath('data.item.id', $item->id)
            ->assertJsonPath('data.other_user.id', $seller->id);

        $this->actingAs($seller)->getJson("/api/conversations/{$id}")->assertOk()->assertJsonPath('data.role', 'seller');
        $this->actingAs($outsider)->getJson("/api/conversations/{$id}")->assertForbidden();
    }

    public function test_first_load_returns_the_latest_messages_in_chronological_order(): void
    {
        [, $buyer, $item] = $this->setup2();
        $id = $this->open($buyer, $item);

        foreach (range(1, 8) as $n) {
            $this->travel(1)->seconds();
            $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['content' => "m{$n}"]);
        }

        $latest = $this->actingAs($buyer)->getJson("/api/conversations/{$id}/messages?limit=3")->json('data');

        // les 3 derniers, du plus ancien au plus récent
        $this->assertSame(['m6', 'm7', 'm8'], collect($latest)->pluck('content')->all());
    }

    // ---------- Messages non lus ----------

    private function unreadTotal(User $user): array
    {
        return $this->actingAs($user)->getJson('/api/conversations/unread')->assertOk()->json('data');
    }

    public function test_new_messages_are_unread_for_the_other_participant_only(): void
    {
        [$seller, $buyer, $item] = $this->setup2();
        $id = $this->open($buyer, $item);

        $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['content' => 'Bonjour']);
        $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['content' => 'Encore là ?']);

        $this->assertSame(['messages' => 2, 'conversations' => 1], $this->unreadTotal($seller));
        $this->assertSame(['messages' => 0, 'conversations' => 0], $this->unreadTotal($buyer)); // ses propres messages ne comptent pas

        $row = $this->actingAs($seller)->getJson('/api/conversations')->json('data.0');
        $this->assertSame(2, $row['unread_count']);
        $this->assertSame(0, $this->actingAs($buyer)->getJson('/api/conversations')->json('data.0.unread_count'));
    }

    public function test_marking_a_conversation_read_clears_its_unread_count(): void
    {
        [$seller, $buyer, $item] = $this->setup2();
        $id = $this->open($buyer, $item);
        $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['content' => 'Bonjour']);

        $this->actingAs($seller)->postJson("/api/conversations/{$id}/read")->assertOk()->assertJsonPath('data.unread_count', 0);

        $this->assertSame(['messages' => 0, 'conversations' => 0], $this->unreadTotal($seller));

        // un message arrivé APRÈS la lecture redevient non lu
        $this->travel(2)->seconds();
        $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['content' => 'Et sinon ?']);
        $this->assertSame(1, $this->unreadTotal($seller)['messages']);
    }

    public function test_only_participants_can_mark_read_and_it_only_affects_their_side(): void
    {
        [$seller, $buyer, $item] = $this->setup2();
        $id = $this->open($buyer, $item);
        $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['content' => 'Bonjour']);
        $this->actingAs($seller)->postJson("/api/conversations/{$id}/messages", ['content' => 'Salut']);

        $this->actingAs(User::factory()->create())->postJson("/api/conversations/{$id}/read")->assertForbidden();

        // l'acheteur lit : sa pastille disparaît, celle du vendeur (qui a déjà répondu, donc lu) reste à 0 aussi
        $this->actingAs($buyer)->postJson("/api/conversations/{$id}/read")->assertOk();
        $this->assertSame(0, $this->unreadTotal($buyer)['messages']);
    }

    public function test_sending_a_message_or_answering_an_offer_counts_as_reading(): void
    {
        [$seller, $buyer, $item] = $this->setup2();
        $id = $this->open($buyer, $item);
        $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['content' => 'Bonjour']);
        $offer = $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['type' => 'offer', 'offer_amount' => 7000])->json('data.id');
        $this->assertSame(2, $this->unreadTotal($seller)['messages']);

        $this->travel(2)->seconds();
        $this->actingAs($seller)->patchJson("/api/messages/{$offer}/offer", ['status' => 'accepted'])->assertOk();

        // le vendeur a répondu : ses messages sont lus ; l'acheteur voit « Offre acceptée » en non lu
        $this->assertSame(0, $this->unreadTotal($seller)['messages']);
        $this->assertSame(1, $this->unreadTotal($buyer)['messages']);
    }

    public function test_system_messages_from_the_server_are_unread_for_the_affected_party(): void
    {
        [$seller, $buyer, $item] = $this->setup2();
        $id = $this->open($buyer, $item);

        // paiement reçu : message système émis « au nom de l'acheteur » → non lu pour le vendeur
        $conversation = \App\Models\Conversation::find($id);
        $conversation->markReadFor($seller->id);
        $this->travel(2)->seconds();
        $conversation->messages()->create(['sender_id' => $buyer->id, 'type' => 'system', 'content' => 'Paiement reçu']);

        $this->assertSame(1, $this->unreadTotal($seller)['messages']);
        $this->assertSame(0, $this->unreadTotal($buyer)['messages']);
    }

    public function test_existing_conversations_summary_includes_unread_on_show(): void
    {
        [$seller, $buyer, $item] = $this->setup2();
        $id = $this->open($buyer, $item);
        $this->actingAs($buyer)->postJson("/api/conversations/{$id}/messages", ['content' => 'Bonjour']);

        $this->actingAs($seller)->getJson("/api/conversations/{$id}")->assertOk()->assertJsonPath('data.unread_count', 1);
    }

    public function test_unread_endpoints_require_authentication(): void
    {
        $this->getJson('/api/conversations/unread')->assertUnauthorized();
    }
}

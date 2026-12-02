<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ItemManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.cloudinary.cloud_name' => 'demo-cloud',
            'services.cloudinary.api_key' => '123456',
            'services.cloudinary.api_secret' => 'secret',
            'services.cloudinary.items_folder' => 'flipit/items',
        ]);
    }

    public function test_seller_can_update_own_available_item(): void
    {
        $me = User::factory()->create();
        $item = Item::factory()->create(['seller_id' => $me->id]);

        $this->actingAs($me)->patchJson("/api/items/{$item->id}", [
            'title' => 'Nouveau titre', 'price' => 12000, 'tags' => ['Retro', 'retro'],
            'images' => [['public_id' => "flipit/items/{$me->id}/nouvelle"]],
        ])->assertOk()
            ->assertJsonPath('data.title', 'Nouveau titre')
            ->assertJsonPath('data.tags', ['retro'])
            ->assertJsonPath('data.images.0.public_id', "flipit/items/{$me->id}/nouvelle");

        $this->assertSame('12000.00', $item->fresh()->price);
    }

    public function test_update_ignores_protected_fields_and_rejects_foreign_photos(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $item = Item::factory()->create(['seller_id' => $me->id]);

        $this->actingAs($me)->patchJson("/api/items/{$item->id}", [
            'seller_id' => $other->id, 'status' => 'sold', 'likes_count' => 99, 'title' => 'ok',
        ])->assertOk();

        $fresh = $item->fresh();
        $this->assertSame($me->id, $fresh->seller_id);
        $this->assertSame('available', $fresh->status);
        $this->assertSame(0, $fresh->likes_count);

        $this->actingAs($me)->patchJson("/api/items/{$item->id}", [
            'images' => [['public_id' => "flipit/items/{$other->id}/volee"]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['images.0.public_id']);
    }

    public function test_only_the_seller_can_update_or_delete(): void
    {
        $item = Item::factory()->create();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->patchJson("/api/items/{$item->id}", ['title' => 'x'])->assertForbidden();
        $this->actingAs($stranger)->deleteJson("/api/items/{$item->id}")->assertForbidden();
        $this->assertDatabaseHas('items', ['id' => $item->id]);
    }

    public function test_reserved_or_sold_items_cannot_be_edited_or_deleted(): void
    {
        $me = User::factory()->create();
        $reserved = Item::factory()->create(['seller_id' => $me->id, 'status' => 'reserved']);

        $this->actingAs($me)->patchJson("/api/items/{$reserved->id}", ['title' => 'x'])->assertUnprocessable();
        $this->actingAs($me)->deleteJson("/api/items/{$reserved->id}")->assertUnprocessable();
    }

    public function test_seller_can_delete_item_without_orders(): void
    {
        $me = User::factory()->create();
        $item = Item::factory()->create(['seller_id' => $me->id]);

        $this->actingAs($me)->deleteJson("/api/items/{$item->id}")->assertOk();
        $this->assertDatabaseMissing('items', ['id' => $item->id]);
    }

    private function orderFor(Item $item, User $buyer, string $status): Order
    {
        return Order::create([
            'item_id' => $item->id, 'buyer_id' => $buyer->id, 'seller_id' => $item->seller_id,
            'item_price' => 1000, 'buyer_protection_fee' => 350, 'total_paid' => 1350, 'status' => $status,
            'paystack_reference' => 'flip-'.fake()->unique()->lexify('????????'),
        ]);
    }

    public function test_item_with_a_paid_or_refunded_order_cannot_be_deleted(): void
    {
        $me = User::factory()->create();

        foreach (['paid_in_escrow', 'disputed', 'completed', 'refunded'] as $status) {
            $item = Item::factory()->create(['seller_id' => $me->id]);
            $this->orderFor($item, User::factory()->create(), $status);

            $this->actingAs($me)->deleteJson("/api/items/{$item->id}")->assertUnprocessable();
            $this->assertDatabaseHas('items', ['id' => $item->id]);
        }
    }

    public function test_abandoned_orders_do_not_prevent_deleting_an_item_and_are_removed_with_it(): void
    {
        $me = User::factory()->create();
        $item = Item::factory()->create(['seller_id' => $me->id]);
        $this->orderFor($item, User::factory()->create(), 'pending_payment');
        $this->orderFor($item, User::factory()->create(), 'cancelled');

        $this->actingAs($me)->deleteJson("/api/items/{$item->id}")->assertOk();

        $this->assertDatabaseMissing('items', ['id' => $item->id]);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_me_items_lists_only_own_items_with_optional_status_filter(): void
    {
        $me = User::factory()->create();
        $mine = Item::factory()->create(['seller_id' => $me->id]);
        $sold = Item::factory()->create(['seller_id' => $me->id, 'status' => 'sold']);
        Item::factory()->create();

        $all = $this->actingAs($me)->getJson('/api/me/items')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([$mine->id, $sold->id], collect($all)->pluck('id')->all());

        $filtered = $this->actingAs($me)->getJson('/api/me/items?status=sold')->json('data');
        $this->assertSame([$sold->id], collect($filtered)->pluck('id')->all());
    }

    public function test_user_can_update_profile_but_not_protected_fields(): void
    {
        $me = User::factory()->create(['phone' => '+2250700000010']);
        User::factory()->create(['phone' => '+2250700000011']);

        $this->actingAs($me)->patchJson('/api/auth/me', [
            'full_name' => 'Awa Koné', 'city' => 'Bouaké', 'commune' => null,
            'wallet_balance' => 999999, 'rating' => 1, 'email' => 'hack@example.com',
        ])->assertOk()->assertJsonPath('user.full_name', 'Awa Koné')->assertJsonPath('user.city', 'Bouaké');

        $fresh = $me->fresh();
        $this->assertSame('0.00', $fresh->wallet_balance);
        $this->assertSame('5.0', $fresh->rating);
        $this->assertNotSame('hack@example.com', $fresh->email);

        $this->actingAs($me)->patchJson('/api/auth/me', ['phone' => '+2250700000011'])
            ->assertUnprocessable()->assertJsonValidationErrors(['phone']);
        $this->actingAs($me)->patchJson('/api/auth/me', ['phone' => '+2250700000010'])->assertOk();
    }

    public function test_root_returns_json_status(): void
    {
        $this->getJson('/')->assertOk()->assertJsonPath('name', 'Flipit API');
    }
}

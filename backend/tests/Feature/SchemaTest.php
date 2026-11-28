<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    private function makeItem(User $seller): string
    {
        $categoryId = DB::table('categories')->insertGetId(['name' => 'Mode Homme', 'slug' => 'mode-homme']);

        return DB::table('items')->insertGetId([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'seller_id' => $seller->id,
            'category_id' => $categoryId,
            'title' => 'Veste en jean',
            'price' => 8000,
            'condition' => 'good',
            'city' => 'Abidjan',
            'images' => json_encode([['thumb_url' => 't', 'full_url' => 'f']]),
        ], 'id');
    }

    private function makeOrder(string $itemId, User $buyer, User $seller, string $status): void
    {
        DB::table('orders')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'item_id' => $itemId,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'item_price' => 8000,
            'buyer_protection_fee' => 700,
            'total_paid' => 8700,
            'status' => $status,
        ]);
    }

    public function test_all_spec_tables_exist(): void
    {
        foreach (['users', 'categories', 'items', 'swipes', 'discovery_collections',
            'conversations', 'messages', 'orders', 'personal_access_tokens'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Table manquante : {$table}");
        }
    }

    public function test_swipe_action_is_constrained_and_unique_per_user_item(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $itemId = $this->makeItem($seller);

        DB::table('swipes')->insert(['user_id' => $buyer->id, 'item_id' => $itemId, 'action' => 'like']);

        $this->expectException(QueryException::class);
        DB::table('swipes')->insert(['user_id' => $buyer->id, 'item_id' => $itemId, 'action' => 'pass']);
    }

    public function test_swipe_rejects_unknown_action(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $itemId = $this->makeItem($seller);

        $this->expectException(QueryException::class);
        DB::table('swipes')->insert(['user_id' => $buyer->id, 'item_id' => $itemId, 'action' => 'love']);
    }

    public function test_only_one_paid_order_per_item(): void
    {
        $seller = User::factory()->create();
        $buyerA = User::factory()->create();
        $buyerB = User::factory()->create();
        $itemId = $this->makeItem($seller);

        // Plusieurs paiements non terminés sont autorisés
        $this->makeOrder($itemId, $buyerA, $seller, 'pending_payment');
        $this->makeOrder($itemId, $buyerB, $seller, 'pending_payment');

        $this->makeOrder($itemId, $buyerA, $seller, 'paid_in_escrow');

        $this->expectException(QueryException::class);
        $this->makeOrder($itemId, $buyerB, $seller, 'paid_in_escrow');
    }

    public function test_order_status_and_participants_are_constrained(): void
    {
        $seller = User::factory()->create();
        $itemId = $this->makeItem($seller);

        $this->expectException(QueryException::class);
        $this->makeOrder($itemId, $seller, $seller, 'pending_payment'); // acheteur = vendeur
    }
}

<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DiscoveryCollection;
use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FeedTest extends TestCase
{
    use RefreshDatabase;

    private function ids($response): array
    {
        return collect($response->json('data'))->pluck('id')->all();
    }

    /** Articles qui correspondent aux filtres (hors compléments "similaires" d'un deck presque vide). */
    private function matchingIds($response): array
    {
        return collect($response->json('data'))->where('is_similar', false)->pluck('id')->values()->all();
    }

    public function test_feed_requires_authentication(): void
    {
        $this->getJson('/api/feed')->assertUnauthorized();
    }

    public function test_feed_never_contains_own_items_or_unavailable_items(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $own = Item::factory()->create(['seller_id' => $me->id]);
        $reserved = Item::factory()->create(['seller_id' => $other->id, 'status' => 'reserved']);
        $sold = Item::factory()->create(['seller_id' => $other->id, 'status' => 'sold']);
        $visible = Item::factory()->create(['seller_id' => $other->id]);

        $ids = $this->ids($this->actingAs($me)->getJson('/api/feed'));

        $this->assertContains($visible->id, $ids);
        $this->assertNotContains($own->id, $ids);
        $this->assertNotContains($reserved->id, $ids);
        $this->assertNotContains($sold->id, $ids);
    }

    public function test_feed_excludes_already_swiped_items(): void
    {
        $me = User::factory()->create();
        $seller = User::factory()->create();
        $liked = Item::factory()->create(['seller_id' => $seller->id]);
        $fresh = Item::factory()->create(['seller_id' => $seller->id]);

        DB::table('swipes')->insert(['user_id' => $me->id, 'item_id' => $liked->id, 'action' => 'pass']);

        $ids = $this->ids($this->actingAs($me)->getJson('/api/feed'));

        $this->assertNotContains($liked->id, $ids);
        $this->assertContains($fresh->id, $ids);
    }

    public function test_feed_excludes_cards_already_in_local_deck(): void
    {
        $me = User::factory()->create();
        $items = Item::factory()->count(3)->create(['seller_id' => User::factory()->create()->id]);

        $ids = $this->ids($this->actingAs($me)->getJson('/api/feed?'.http_build_query([
            'exclude' => [$items[0]->id, $items[1]->id],
        ])));

        $this->assertSame([$items[2]->id], $ids);
    }

    public function test_feed_default_limit_is_15_and_limit_is_capped(): void
    {
        $me = User::factory()->create();
        Item::factory()->count(20)->create(['seller_id' => User::factory()->create()->id]);

        $this->assertCount(15, $this->actingAs($me)->getJson('/api/feed')->json('data'));
        $this->assertCount(4, $this->actingAs($me)->getJson('/api/feed?limit=4')->json('data'));
        $this->actingAs($me)->getJson('/api/feed?limit=500')->assertUnprocessable();
    }

    public function test_feed_ranks_by_likes_and_freshness(): void
    {
        $me = User::factory()->create();
        $seller = User::factory()->create();

        $old = Item::factory()->create(['seller_id' => $seller->id, 'created_at' => now()->subDays(30)]);
        $recent = Item::factory()->create(['seller_id' => $seller->id, 'created_at' => now()->subHours(2)]);
        $popularOld = Item::factory()->create([
            'seller_id' => $seller->id, 'created_at' => now()->subDays(30), 'likes_count' => 200,
        ]);

        $ids = $this->ids($this->actingAs($me)->getJson('/api/feed'));

        $this->assertSame([$popularOld->id, $recent->id, $old->id], $ids);
    }

    public function test_feed_filters_by_category_including_children_price_and_city(): void
    {
        $me = User::factory()->create();
        $seller = User::factory()->create();
        $parent = Category::factory()->create(['slug' => 'mode']);
        $child = Category::factory()->create(['slug' => 'mode-homme', 'parent_id' => $parent->id]);
        $other = Category::factory()->create(['slug' => 'tech']);

        $inChild = Item::factory()->create(['seller_id' => $seller->id, 'category_id' => $child->id, 'price' => 5000]);
        $expensive = Item::factory()->create(['seller_id' => $seller->id, 'category_id' => $child->id, 'price' => 90000]);
        $otherCat = Item::factory()->create(['seller_id' => $seller->id, 'category_id' => $other->id, 'price' => 5000]);
        $bouake = Item::factory()->create(['seller_id' => $seller->id, 'category_id' => $child->id, 'price' => 5000, 'city' => 'Bouaké']);

        $response = $this->actingAs($me)->getJson('/api/feed?category_slug=mode&max_price=10000&city=Abidjan');

        $this->assertSame([$inChild->id], $this->matchingIds($response));
    }

    public function test_feed_applies_collection_rules(): void
    {
        $me = User::factory()->create();
        $seller = User::factory()->create();

        DiscoveryCollection::create([
            'title' => 'Vintage', 'slug' => 'vintage', 'banner_image_url' => 'x',
            'filter_rules' => ['max_price' => 10000, 'tags' => ['vintage', 'streetwear'], 'conditions' => ['good', 'like_new']],
        ]);

        $match = Item::factory()->create(['seller_id' => $seller->id, 'price' => 8000, 'tags' => ['vintage', 'jean']]);
        Item::factory()->create(['seller_id' => $seller->id, 'price' => 20000, 'tags' => ['vintage']]);
        Item::factory()->create(['seller_id' => $seller->id, 'price' => 5000, 'tags' => ['sport']]);
        Item::factory()->create(['seller_id' => $seller->id, 'price' => 5000, 'tags' => ['vintage'], 'condition' => 'fair']);

        $response = $this->actingAs($me)->getJson('/api/feed?collection_slug=vintage&city=Abidjan');

        $this->assertSame([$match->id], $this->matchingIds($response));
    }

    public function test_unknown_or_expired_collection_returns_empty_feed(): void
    {
        $me = User::factory()->create();
        Item::factory()->create(['seller_id' => User::factory()->create()->id]);
        DiscoveryCollection::create([
            'title' => 'Old', 'slug' => 'old', 'banner_image_url' => 'x',
            'filter_rules' => [], 'expires_at' => now()->subDay(),
        ]);

        $this->assertSame([], $this->matchingIds($this->actingAs($me)->getJson('/api/feed?collection_slug=old')));
        $this->assertSame([], $this->matchingIds($this->actingAs($me)->getJson('/api/feed?collection_slug=nope')));
    }

    public function test_exhausted_deck_is_completed_with_similar_items_from_same_city(): void
    {
        $me = User::factory()->create(['city' => 'Abidjan']);
        $seller = User::factory()->create();
        $shoes = Category::factory()->create(['slug' => 'chaussures']);
        $other = Category::factory()->create(['slug' => 'maison']);

        $match = Item::factory()->create(['seller_id' => $seller->id, 'category_id' => $shoes->id]);
        $similar = Item::factory()->create(['seller_id' => $seller->id, 'category_id' => $other->id]);
        $elsewhere = Item::factory()->create(['seller_id' => $seller->id, 'category_id' => $other->id, 'city' => 'Bouaké']);

        $response = $this->actingAs($me)->getJson('/api/feed?category_slug=chaussures');

        $response->assertOk()->assertJsonPath('is_exhausted', true);
        $this->assertSame([$match->id, $similar->id], $this->ids($response));
        $this->assertNotContains($elsewhere->id, $this->ids($response));
        $this->assertFalse($response->json('data.0.is_similar'));
        $this->assertTrue($response->json('data.1.is_similar'));
    }

    public function test_full_deck_is_not_exhausted(): void
    {
        $me = User::factory()->create();
        Item::factory()->count(6)->create(['seller_id' => User::factory()->create()->id]);

        $this->actingAs($me)->getJson('/api/feed')->assertJsonPath('is_exhausted', false);
    }

    public function test_feed_cards_expose_seller_summary_without_sensitive_data(): void
    {
        $me = User::factory()->create();
        Item::factory()->create(['seller_id' => User::factory()->create(['full_name' => 'Awa Koné'])->id]);

        $card = $this->actingAs($me)->getJson('/api/feed')->json('data.0');

        $this->assertSame('Awa Koné', $card['seller']['full_name']);
        $this->assertArrayNotHasKey('email', $card['seller']);
        $this->assertArrayNotHasKey('phone', $card['seller']);
        $this->assertArrayNotHasKey('wallet_balance', $card['seller']);
    }
}

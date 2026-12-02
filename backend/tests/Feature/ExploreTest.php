<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DiscoveryCollection;
use App\Models\Item;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExploreTest extends TestCase
{
    use RefreshDatabase;

    private function collection(array $override = []): DiscoveryCollection
    {
        return DiscoveryCollection::create(array_merge([
            'title' => 'Pépites à moins de 10 000 FCFA',
            'slug' => 'pepites-10000',
            'banner_image_url' => 'https://example.com/banner.webp',
            'filter_rules' => ['max_price' => 10000],
            'is_featured' => true,
        ], $override));
    }

    public function test_explore_requires_authentication(): void
    {
        $this->getJson('/api/explore')->assertUnauthorized();
    }

    public function test_seeder_creates_the_six_spec_categories_and_is_idempotent(): void
    {
        $this->seed(CategorySeeder::class);
        $this->seed(CategorySeeder::class);

        $this->assertSame(6, Category::count());
        $this->assertSame(
            ['Mode Homme', 'Mode Femme', 'Chaussures', 'Tech & Gadgets', 'Maison & Déco', 'Beauté'],
            Category::orderBy('sort_order')->pluck('name')->all()
        );
    }

    public function test_seeder_does_not_overwrite_later_edits(): void
    {
        $this->seed(CategorySeeder::class);
        Category::where('slug', 'beaute')->update(['name' => 'Beauté & Soins', 'is_active' => false]);

        $this->seed(CategorySeeder::class);

        $category = Category::where('slug', 'beaute')->first();
        $this->assertSame('Beauté & Soins', $category->name);
        $this->assertFalse($category->is_active);
    }

    public function test_explore_returns_featured_active_collections_in_order(): void
    {
        $this->collection(['slug' => 'b', 'title' => 'B', 'sort_order' => 2]);
        $this->collection(['slug' => 'a', 'title' => 'A', 'sort_order' => 1]);
        $this->collection(['slug' => 'hidden', 'is_featured' => false]);
        $this->collection(['slug' => 'expired', 'expires_at' => now()->subDay()]);

        $response = $this->actingAs(User::factory()->create())->getJson('/api/explore')->assertOk();

        $this->assertSame(['a', 'b'], collect($response->json('featured_collections'))->pluck('slug')->all());
        $this->assertArrayNotHasKey('filter_rules', $response->json('featured_collections.0'));
    }

    public function test_explore_returns_category_tree_with_available_counts(): void
    {
        $me = User::factory()->create();
        $seller = User::factory()->create();
        $mode = Category::factory()->create(['name' => 'Mode', 'slug' => 'mode', 'sort_order' => 1]);
        $homme = Category::factory()->create(['name' => 'Homme', 'slug' => 'homme', 'parent_id' => $mode->id]);
        $tech = Category::factory()->create(['name' => 'Tech', 'slug' => 'tech', 'sort_order' => 2]);
        Category::factory()->create(['name' => 'Cachée', 'slug' => 'cachee', 'is_active' => false]);

        Item::factory()->count(2)->create(['seller_id' => $seller->id, 'category_id' => $homme->id]);
        Item::factory()->create(['seller_id' => $seller->id, 'category_id' => $mode->id]);
        Item::factory()->create(['seller_id' => $seller->id, 'category_id' => $tech->id, 'status' => 'sold']);

        $tree = $this->actingAs($me)->getJson('/api/explore')->json('categories');

        $this->assertSame(['mode', 'tech'], collect($tree)->pluck('slug')->all());
        $this->assertSame(3, $tree[0]['available_count']);   // 1 directe + 2 dans « Homme »
        $this->assertSame(2, $tree[0]['children'][0]['available_count']);
        $this->assertSame('homme', $tree[0]['children'][0]['slug']);
        $this->assertSame(0, $tree[1]['available_count']);   // l'article vendu ne compte pas
        $this->assertSame([], $tree[1]['children']);
    }

    public function test_counts_exclude_own_items_and_already_swiped_items(): void
    {
        $me = User::factory()->create();
        $seller = User::factory()->create();
        $category = Category::factory()->create(['slug' => 'chaussures']);

        Item::factory()->create(['seller_id' => $me->id, 'category_id' => $category->id]);
        $swiped = Item::factory()->create(['seller_id' => $seller->id, 'category_id' => $category->id]);
        Item::factory()->create(['seller_id' => $seller->id, 'category_id' => $category->id]);
        DB::table('swipes')->insert(['user_id' => $me->id, 'item_id' => $swiped->id, 'action' => 'pass']);

        $tree = $this->actingAs($me)->getJson('/api/explore')->json('categories');

        $this->assertSame(1, $tree[0]['available_count']);
    }
}

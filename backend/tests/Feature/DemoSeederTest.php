<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DiscoveryCollection;
use App\Models\Item;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(DemoSeeder::class);
        $counts = [User::count(), Item::count(), Category::count(), DiscoveryCollection::count()];

        $this->seed(DemoSeeder::class);

        $this->assertSame($counts, [User::count(), Item::count(), Category::count(), DiscoveryCollection::count()]);
        $this->assertSame(5, User::count());
        $this->assertSame(6, Category::count());
        $this->assertSame(3, DiscoveryCollection::count());
        $this->assertGreaterThanOrEqual(30, Item::count());
    }

    public function test_every_category_has_items_and_all_items_are_valid(): void
    {
        $this->seed(DemoSeeder::class);

        foreach (Category::all() as $category) {
            $this->assertGreaterThanOrEqual(4, Item::where('category_id', $category->id)->count(), $category->slug);
        }

        Item::all()->each(function (Item $item) {
            $this->assertSame('available', $item->status);
            $this->assertSame('XOF', $item->currency);
            $this->assertNotEmpty($item->images[0]['thumb_url']);
            $this->assertNotEmpty($item->tags);
        });
    }

    public function test_demo_accounts_cannot_be_logged_into(): void
    {
        $this->seed(DemoSeeder::class);

        foreach (User::all() as $user) {
            $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'demo-password'])->assertUnprocessable();
            $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertUnprocessable();
            $this->assertTrue(Hash::isHashed($user->password_hash));
        }
    }

    public function test_every_featured_collection_returns_enough_items_in_the_feed(): void
    {
        $this->seed(DemoSeeder::class);
        $me = User::factory()->create();

        $explore = $this->actingAs($me)->getJson('/api/explore')->assertOk();
        $this->assertCount(3, $explore->json('featured_collections'));
        $this->assertSame(6, count($explore->json('categories')));

        foreach ($explore->json('featured_collections') as $collection) {
            $items = $this->actingAs($me)->getJson('/api/feed?collection_slug='.$collection['slug'].'&city=Abidjan')
                ->json('data');
            $matching = collect($items)->where('is_similar', false);

            $this->assertGreaterThanOrEqual(3, $matching->count(), "collection {$collection['slug']}");
        }
    }

    public function test_new_user_gets_a_full_deck_and_never_sees_own_items(): void
    {
        $this->seed(DemoSeeder::class);
        $me = User::factory()->create(['city' => 'Abidjan']);

        $response = $this->actingAs($me)->getJson('/api/feed')->assertOk();

        $this->assertCount(15, $response->json('data'));
        $this->assertFalse($response->json('is_exhausted'));

        foreach ($response->json('data') as $card) {
            $this->assertNotSame($me->id, $card['seller']['id']);
        }
    }

    public function test_collection_banner_and_category_covers_are_filled(): void
    {
        $this->seed(DemoSeeder::class);

        $this->assertSame(0, Category::whereNull('cover_image_url')->count());
        $this->assertSame(0, DiscoveryCollection::whereNull('banner_image_url')->count());
    }
}

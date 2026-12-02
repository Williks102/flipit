<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ItemTest extends TestCase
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

    private function payload(User $seller, array $override = []): array
    {
        return array_merge([
            'category_id' => Category::factory()->create()->id,
            'title' => 'Veste en jean vintage',
            'description' => 'Très bon état, taille M.',
            'price' => 8000,
            'condition' => 'like_new',
            'size' => 'M',
            'tags' => ['Vintage', ' jean ', 'vintage'],
            'images' => [
                ['public_id' => "flipit/items/{$seller->id}/abc123"],
                ['public_id' => "flipit/items/{$seller->id}/def_456"],
            ],
        ], $override);
    }

    public function test_signature_requires_authentication(): void
    {
        $this->postJson('/api/uploads/signature')->assertUnauthorized();
    }

    public function test_signature_is_scoped_to_the_seller_folder_and_valid(): void
    {
        $me = User::factory()->create();

        $response = $this->actingAs($me)->postJson('/api/uploads/signature')->assertOk();

        $data = $response->json();
        $this->assertSame('demo-cloud', $data['cloud_name']);
        $this->assertSame('123456', $data['api_key']);
        $this->assertSame("flipit/items/{$me->id}", $data['folder']);
        $this->assertSame(
            sha1("folder=flipit/items/{$me->id}&timestamp={$data['timestamp']}secret"),
            $data['signature']
        );
        $this->assertStringNotContainsString('secret', json_encode($data));
        $this->assertSame('https://api.cloudinary.com/v1_1/demo-cloud/image/upload', $data['upload_url']);
    }

    public function test_signature_returns_503_when_cloudinary_is_not_configured(): void
    {
        config(['services.cloudinary.api_secret' => null]);

        $this->actingAs(User::factory()->create())->postJson('/api/uploads/signature')->assertStatus(503);
    }

    public function test_seller_can_publish_an_item(): void
    {
        $me = User::factory()->create(['city' => 'Abidjan', 'commune' => 'Cocody']);

        $response = $this->actingAs($me)->postJson('/api/items', $this->payload($me))
            ->assertCreated()
            ->assertJsonPath('data.status', 'available')
            ->assertJsonPath('data.currency', 'XOF')
            ->assertJsonPath('data.city', 'Abidjan')
            ->assertJsonPath('data.commune', 'Cocody')
            ->assertJsonPath('data.seller.id', $me->id)
            ->assertJsonPath('data.tags', ['vintage', 'jean']);

        $images = $response->json('data.images');
        $this->assertCount(2, $images);
        $this->assertStringStartsWith('https://res.cloudinary.com/demo-cloud/image/upload/', $images[0]['thumb_url']);
        $this->assertStringContainsString('f_webp', $images[0]['thumb_url']);
        $this->assertStringContainsString('w_800,h_1200', $images[0]['thumb_url']);
        $this->assertStringContainsString('f_webp', $images[0]['full_url']);
        $this->assertStringEndsWith("flipit/items/{$me->id}/abc123", $images[0]['full_url']);

        $this->assertDatabaseHas('items', ['seller_id' => $me->id, 'title' => 'Veste en jean vintage', 'status' => 'available']);
        $this->assertSame(['vintage', 'jean'], Item::first()->tags);
    }

    public function test_published_item_appears_in_other_users_feed_but_not_in_own(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();

        $id = $this->actingAs($seller)->postJson('/api/items', $this->payload($seller))->json('data.id');

        $buyerIds = collect($this->actingAs($buyer)->getJson('/api/feed')->json('data'))->pluck('id')->all();
        $sellerIds = collect($this->actingAs($seller)->getJson('/api/feed')->json('data'))->pluck('id')->all();

        $this->assertContains($id, $buyerIds);
        $this->assertNotContains($id, $sellerIds);
    }

    public function test_cannot_use_photos_from_another_sellers_folder(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($me)->postJson('/api/items', $this->payload($me, [
            'images' => [['public_id' => "flipit/items/{$other->id}/abc123"]],
        ]))->assertUnprocessable()->assertJsonValidationErrors(['images.0.public_id']);

        $this->assertDatabaseCount('items', 0);
    }

    public function test_cannot_send_external_urls_or_path_tricks_as_photos(): void
    {
        $me = User::factory()->create();

        foreach ([
            'https://evil.example.com/a.jpg',
            "flipit/items/{$me->id}/../other/abc",
            "flipit/items/{$me->id}/a/b",
            "flipit/items/{$me->id}/",
        ] as $bad) {
            $this->actingAs($me)->postJson('/api/items', $this->payload($me, [
                'images' => [['public_id' => $bad]],
            ]))->assertUnprocessable()->assertJsonValidationErrors(['images.0.public_id']);
        }

        $this->assertDatabaseCount('items', 0);
    }

    public function test_validation_rules(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->postJson('/api/items', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id', 'title', 'price', 'condition', 'images']);

        $this->actingAs($me)->postJson('/api/items', $this->payload($me, ['price' => 0]))
            ->assertUnprocessable()->assertJsonValidationErrors(['price']);

        $this->actingAs($me)->postJson('/api/items', $this->payload($me, ['condition' => 'cassé']))
            ->assertUnprocessable()->assertJsonValidationErrors(['condition']);

        $this->actingAs($me)->postJson('/api/items', $this->payload($me, ['category_id' => 9999]))
            ->assertUnprocessable()->assertJsonValidationErrors(['category_id']);

        $tooMany = array_map(fn ($i) => ['public_id' => "flipit/items/{$me->id}/p{$i}"], range(1, 9));
        $this->actingAs($me)->postJson('/api/items', $this->payload($me, ['images' => $tooMany]))
            ->assertUnprocessable()->assertJsonValidationErrors(['images']);

        $dup = [['public_id' => "flipit/items/{$me->id}/same"], ['public_id' => "flipit/items/{$me->id}/same"]];
        $this->actingAs($me)->postJson('/api/items', $this->payload($me, ['images' => $dup]))
            ->assertUnprocessable();
    }

    public function test_inactive_category_is_rejected(): void
    {
        $me = User::factory()->create();
        $inactive = Category::factory()->create(['is_active' => false]);

        $this->actingAs($me)->postJson('/api/items', $this->payload($me, ['category_id' => $inactive->id]))
            ->assertUnprocessable()->assertJsonValidationErrors(['category_id']);
    }

    public function test_client_cannot_set_seller_status_or_likes(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($me)->postJson('/api/items', $this->payload($me, [
            'seller_id' => $other->id, 'status' => 'sold', 'likes_count' => 999, 'currency' => 'EUR',
        ]))->assertCreated();

        $item = Item::first();
        $this->assertSame($me->id, $item->seller_id);
        $this->assertSame('available', $item->status);
        $this->assertSame(0, $item->likes_count);
        $this->assertSame('XOF', $item->currency);
    }

    public function test_publishing_requires_authentication(): void
    {
        $this->postJson('/api/items', [])->assertUnauthorized();
    }

    public function test_show_returns_item_with_seller(): void
    {
        $me = User::factory()->create();
        $item = Item::factory()->create(['tags' => ['vintage']]);

        $this->actingAs($me)->getJson("/api/items/{$item->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $item->id)
            ->assertJsonPath('data.tags', ['vintage'])
            ->assertJsonPath('data.seller.id', $item->seller_id)
            ->assertJsonMissingPath('data.seller.email');

        $this->actingAs($me)->getJson('/api/items/'.\Illuminate\Support\Str::uuid())->assertNotFound();
    }

    public function test_show_requires_authentication(): void
    {
        $item = Item::factory()->create();

        $this->getJson("/api/items/{$item->id}")->assertUnauthorized();
    }

    public function test_signature_ignores_stray_spaces_newlines_and_quotes_in_the_configuration(): void
    {
        // Cas réel : variable collée avec un espace, un retour à la ligne ou des guillemets sur l'hébergeur
        config([
            'services.cloudinary.cloud_name' => " demo-cloud\n",
            'services.cloudinary.api_key' => '"123456"',
            'services.cloudinary.api_secret' => ' secret ',
        ]);
        $me = User::factory()->create();

        $data = $this->actingAs($me)->postJson('/api/uploads/signature')->assertOk()->json();

        $this->assertSame('https://api.cloudinary.com/v1_1/demo-cloud/image/upload', $data['upload_url']);
        $this->assertSame('demo-cloud', $data['cloud_name']);
        $this->assertSame('123456', $data['api_key']);
        $this->assertSame(sha1("folder=flipit/items/{$me->id}&timestamp={$data['timestamp']}secret"), $data['signature']);
    }

    public function test_image_urls_follow_the_current_thumbnail_format_even_for_older_items(): void
    {
        $seller = User::factory()->create();
        $old = Item::factory()->create(['seller_id' => $seller->id, 'images' => [
            ['public_id' => "flipit/items/{$seller->id}/abc", 'thumb_url' => 'https://res.cloudinary.com/demo-cloud/image/upload/c_fill,w_600,h_750/old', 'full_url' => 'x'],
        ]]);
        $demo = Item::factory()->create(['images' => [['public_id' => 'demo/picsum', 'thumb_url' => 'https://picsum.photos/seed/a/600/750', 'full_url' => 'https://picsum.photos/seed/a/1200/1500']]]);

        $this->actingAs($seller)->getJson("/api/items/{$old->id}")->assertOk()
            ->assertJsonPath('data.images.0.thumb_url', "https://res.cloudinary.com/demo-cloud/image/upload/c_fill,g_auto,w_800,h_1200,q_auto,f_webp/flipit/items/{$seller->id}/abc");
        $this->actingAs($seller)->getJson("/api/items/{$demo->id}")->assertOk()
            ->assertJsonPath('data.images.0.thumb_url', 'https://picsum.photos/seed/a/600/750');
    }
}

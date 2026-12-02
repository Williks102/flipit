<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SwipeTest extends TestCase
{
    use RefreshDatabase;

    private function item(array $attrs = []): Item
    {
        return Item::factory()->create($attrs);
    }

    public function test_swipes_require_authentication(): void
    {
        $this->postJson('/api/swipes', [])->assertUnauthorized();
        $this->deleteJson('/api/swipes/last')->assertUnauthorized();
        $this->getJson('/api/wishlist')->assertUnauthorized();
    }

    public function test_like_records_swipe_and_increments_likes_count(): void
    {
        $me = User::factory()->create();
        $item = $this->item();

        $this->actingAs($me)->postJson('/api/swipes', ['item_id' => $item->id, 'action' => 'like'])
            ->assertCreated()->assertJsonPath('action', 'like');

        $this->assertDatabaseHas('swipes', ['user_id' => $me->id, 'item_id' => $item->id, 'action' => 'like']);
        $this->assertSame(1, $item->fresh()->likes_count);
    }

    public function test_pass_does_not_increment_likes_count_but_super_like_counts_as_a_like(): void
    {
        $me = User::factory()->create();
        $a = $this->item();
        $b = $this->item();

        $this->actingAs($me)->postJson('/api/swipes', ['item_id' => $a->id, 'action' => 'pass'])->assertCreated();
        $this->actingAs($me)->postJson('/api/swipes', ['item_id' => $b->id, 'action' => 'super_like'])->assertCreated();

        $this->assertSame(0, $a->fresh()->likes_count);
        $this->assertSame(1, $b->fresh()->likes_count);
    }

    public function test_switching_between_like_and_super_like_keeps_the_count_stable(): void
    {
        $me = User::factory()->create();
        $item = $this->item();

        $this->actingAs($me)->postJson('/api/swipes', ['item_id' => $item->id, 'action' => 'like'])->assertCreated();
        $this->actingAs($me)->postJson('/api/swipes', ['item_id' => $item->id, 'action' => 'super_like'])->assertCreated();
        $this->assertSame(1, $item->fresh()->likes_count); // ne baisse plus

        $this->actingAs($me)->postJson('/api/swipes', ['item_id' => $item->id, 'action' => 'pass'])->assertCreated();
        $this->assertSame(0, $item->fresh()->likes_count);
    }

    public function test_repeating_or_changing_a_swipe_keeps_likes_count_consistent(): void
    {
        $me = User::factory()->create();
        $item = $this->item();
        $like = ['item_id' => $item->id, 'action' => 'like'];

        $this->actingAs($me)->postJson('/api/swipes', $like)->assertCreated();
        $this->actingAs($me)->postJson('/api/swipes', $like)->assertCreated(); // idempotent
        $this->assertSame(1, $item->fresh()->likes_count);
        $this->assertSame(1, DB::table('swipes')->count());

        $this->actingAs($me)->postJson('/api/swipes', ['item_id' => $item->id, 'action' => 'pass'])->assertCreated();
        $this->assertSame(0, $item->fresh()->likes_count);
        $this->assertDatabaseHas('swipes', ['item_id' => $item->id, 'action' => 'pass']);
    }

    public function test_user_cannot_swipe_own_item(): void
    {
        $me = User::factory()->create();
        $own = $this->item(['seller_id' => $me->id]);

        $this->actingAs($me)->postJson('/api/swipes', ['item_id' => $own->id, 'action' => 'like'])
            ->assertUnprocessable();

        $this->assertDatabaseCount('swipes', 0);
        $this->assertSame(0, $own->fresh()->likes_count);
    }

    public function test_swipe_validation(): void
    {
        $me = User::factory()->create();
        $item = $this->item();

        $this->actingAs($me)->postJson('/api/swipes', ['item_id' => $item->id, 'action' => 'love'])
            ->assertUnprocessable()->assertJsonValidationErrors(['action']);
        $this->actingAs($me)->postJson('/api/swipes', ['item_id' => 'pas-un-uuid', 'action' => 'like'])
            ->assertUnprocessable()->assertJsonValidationErrors(['item_id']);
        $this->actingAs($me)->postJson('/api/swipes', ['item_id' => (string) \Illuminate\Support\Str::uuid(), 'action' => 'like'])
            ->assertUnprocessable()->assertJsonValidationErrors(['item_id']);
    }

    public function test_swiped_item_disappears_from_feed(): void
    {
        $me = User::factory()->create();
        $item = $this->item();

        $this->actingAs($me)->postJson('/api/swipes', ['item_id' => $item->id, 'action' => 'pass']);

        $ids = collect($this->actingAs($me)->getJson('/api/feed')->json('data'))->pluck('id');
        $this->assertNotContains($item->id, $ids->all());
    }

    public function test_rewind_restores_last_pass_within_five_minutes(): void
    {
        $me = User::factory()->create();
        $item = $this->item();
        $this->actingAs($me)->postJson('/api/swipes', ['item_id' => $item->id, 'action' => 'pass']);

        $this->actingAs($me)->deleteJson('/api/swipes/last')
            ->assertOk()->assertJsonPath('data.id', $item->id);

        $this->assertDatabaseCount('swipes', 0);
        $ids = collect($this->actingAs($me)->getJson('/api/feed')->json('data'))->pluck('id')->all();
        $this->assertContains($item->id, $ids);
    }

    public function test_rewind_is_refused_after_five_minutes_or_for_likes(): void
    {
        $me = User::factory()->create();
        $old = $this->item();
        $liked = $this->item();

        $this->actingAs($me)->postJson('/api/swipes', ['item_id' => $old->id, 'action' => 'pass']);
        $this->actingAs($me)->postJson('/api/swipes', ['item_id' => $liked->id, 'action' => 'like']);

        $this->travel(6)->minutes();

        $this->actingAs($me)->deleteJson('/api/swipes/last')->assertNotFound();
        $this->assertDatabaseCount('swipes', 2);
    }

    public function test_rewind_only_affects_the_current_user(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $item = $this->item();
        $this->actingAs($other)->postJson('/api/swipes', ['item_id' => $item->id, 'action' => 'pass']);

        $this->actingAs($me)->deleteJson('/api/swipes/last')->assertNotFound();
        $this->assertDatabaseHas('swipes', ['user_id' => $other->id, 'item_id' => $item->id]);
    }

    public function test_wishlist_lists_liked_available_items_only(): void
    {
        $me = User::factory()->create();
        $liked = $this->item();
        $superLiked = $this->item();
        $passed = $this->item();
        $sold = $this->item(['status' => 'sold']);

        foreach ([[$liked, 'like'], [$passed, 'pass'], [$sold, 'like']] as [$item, $action]) {
            $this->actingAs($me)->postJson('/api/swipes', ['item_id' => $item->id, 'action' => $action]);
        }
        $this->travel(1)->seconds();
        $this->actingAs($me)->postJson('/api/swipes', ['item_id' => $superLiked->id, 'action' => 'super_like']);

        $ids = collect($this->actingAs($me)->getJson('/api/wishlist')->json('data'))->pluck('id')->all();

        $this->assertSame([$superLiked->id, $liked->id], $ids);
    }
}

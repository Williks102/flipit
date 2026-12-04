<?php

namespace Tests\Feature;

use App\Models\AdminAuditLog;
use App\Models\Category;
use App\Models\DiscoveryCollection;
use App\Models\Item;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.paystack.secret_key' => 'sk_test_x', 'services.paystack.base_url' => 'https://api.paystack.co']);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        return $admin;
    }

    private function order(string $status, array $override = []): Order
    {
        $item = Item::factory()->create(['price' => 10000, 'status' => in_array($status, ['pending_payment']) ? 'available' : 'reserved']);

        $createdAt = $override['created_at'] ?? null;
        unset($override['created_at']); // created_at n'est pas modifiable par assignation : on l'applique à part

        $order = Order::create(array_merge([
            'item_id' => $item->id, 'buyer_id' => User::factory()->create()->id, 'seller_id' => $item->seller_id,
            'item_price' => 10000, 'buyer_protection_fee' => 800, 'total_paid' => 10800, 'status' => $status,
            'delivery_pin' => '4821', 'paystack_reference' => 'flip-'.fake()->unique()->lexify('????????'),
        ], $override));

        if ($createdAt) {
            \Illuminate\Support\Facades\DB::table('orders')->where('id', $order->id)->update(['created_at' => $createdAt]);
        }

        return $order->fresh();
    }

    private function fakePaystack(): void
    {
        Http::fake(['api.paystack.co/refund' => Http::response(['status' => true, 'data' => ['status' => 'pending']])]);
    }

    // ---------- Accès ----------

    public function test_admin_routes_are_closed_to_anonymous_and_regular_users(): void
    {
        $paths = ['stats', 'orders', 'users', 'items', 'collections', 'categories', 'audit'];

        foreach ($paths as $path) {
            $this->getJson("/api/admin/{$path}")->assertUnauthorized();
        }

        $user = User::factory()->create();
        foreach ($paths as $path) {
            $this->actingAs($user)->getJson("/api/admin/{$path}")->assertForbidden();
        }

        $this->actingAs($this->admin())->getJson('/api/admin/stats')->assertOk();
    }

    public function test_a_user_cannot_become_admin_through_the_public_api(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'full_name' => 'Pirate', 'email' => 'pirate@example.com', 'phone' => '+2250700000999', 'password' => 'motdepasse123',
            'is_admin' => true, 'blocked_at' => null, 'accept_terms' => true,
        ])->assertCreated();

        $this->assertFalse((bool) User::find($response->json('user.id'))->is_admin);

        $user = User::find($response->json('user.id'));
        $this->actingAs($user)->patchJson('/api/auth/me', ['is_admin' => true, 'full_name' => 'Pirate 2'])->assertOk();
        $this->assertFalse((bool) $user->fresh()->is_admin);
        $this->actingAs($user)->getJson('/api/admin/stats')->assertForbidden();
    }

    public function test_the_app_can_tell_who_is_admin_from_the_profile(): void
    {
        $this->actingAs($this->admin())->getJson('/api/auth/me')->assertJsonPath('user.is_admin', true);
        $this->actingAs(User::factory()->create()->fresh())->getJson('/api/auth/me')->assertJsonPath('user.is_admin', false);
    }

    // ---------- Seeder ----------

    public function test_seeder_creates_the_admin_from_the_environment_and_is_idempotent(): void
    {
        config(['flipit.admin.email' => ' Admin@Flipit.Test ', 'flipit.admin.password' => 'un-mot-de-passe-solide']);

        $this->seed(AdminSeeder::class);
        $this->seed(AdminSeeder::class);

        $admin = User::where('email', 'admin@flipit.test')->first();
        $this->assertNotNull($admin);
        $this->assertTrue($admin->is_admin);
        $this->assertSame(1, User::count());
        $this->assertTrue(Hash::check('un-mot-de-passe-solide', $admin->password_hash));
        $this->postJson('/api/auth/login', ['email' => 'admin@flipit.test', 'password' => 'un-mot-de-passe-solide'])->assertOk();
    }

    public function test_seeder_rotates_the_password_when_the_environment_changes(): void
    {
        config(['flipit.admin.email' => 'admin@flipit.test', 'flipit.admin.password' => 'premier-mot-de-passe']);
        $this->seed(AdminSeeder::class);

        config(['flipit.admin.password' => 'second-mot-de-passe!']);
        $this->seed(AdminSeeder::class);

        $this->postJson('/api/auth/login', ['email' => 'admin@flipit.test', 'password' => 'premier-mot-de-passe'])->assertUnprocessable();
        $this->postJson('/api/auth/login', ['email' => 'admin@flipit.test', 'password' => 'second-mot-de-passe!'])->assertOk();
    }

    public function test_seeder_does_nothing_without_credentials_and_refuses_a_weak_password(): void
    {
        config(['flipit.admin.email' => null, 'flipit.admin.password' => null]);
        $this->seed(AdminSeeder::class);
        $this->assertSame(0, User::count());

        config(['flipit.admin.email' => 'admin@flipit.test', 'flipit.admin.password' => 'court']);
        $this->seed(AdminSeeder::class);
        $this->assertSame(0, User::count());
    }

    public function test_seeder_promotes_an_existing_account(): void
    {
        $existing = User::factory()->create(['email' => 'moi@example.com', 'full_name' => 'Mon Nom']);
        config(['flipit.admin.email' => 'moi@example.com', 'flipit.admin.password' => 'un-mot-de-passe-solide']);

        $this->seed(AdminSeeder::class);

        $this->assertTrue($existing->fresh()->is_admin);
        $this->assertSame('Mon Nom', $existing->fresh()->full_name); // son profil n'est pas écrasé
    }

    // ---------- Tableau de bord ----------

    public function test_dashboard_reports_money_and_what_needs_attention(): void
    {
        $this->order('paid_in_escrow');
        $this->order('paid_in_escrow', ['created_at' => now()->subDays(5)]);
        $this->order('disputed', ['dispute_reason' => 'Article non conforme']);
        $done = $this->order('completed');
        User::whereKey($done->seller_id)->update(['wallet_balance' => 10000]);

        $stats = $this->actingAs($this->admin())->getJson('/api/admin/stats')->assertOk()->json('data');

        $this->assertSame(1, $stats['orders']['disputed']);
        $this->assertSame(2, $stats['orders']['paid_in_escrow']);
        $this->assertSame(3 * 10800, $stats['money']['in_escrow']);   // 2 payées + 1 litige : argent détenu
        $this->assertSame(10000, $stats['money']['sales_volume']);
        $this->assertSame(800, $stats['money']['platform_fees']);
        $this->assertSame(10000, $stats['money']['sellers_wallets']);
        $this->assertSame(1, $stats['attention']['disputed_orders']);
        $this->assertSame(1, $stats['attention']['stuck_orders']);
    }

    // ---------- Commandes ----------

    public function test_orders_are_listed_disputes_first_with_filters(): void
    {
        $paid = $this->order('paid_in_escrow');
        $disputed = $this->order('disputed', ['dispute_reason' => 'Article non conforme aux photos']);
        $completed = $this->order('completed');
        $this->order('cancelled');

        $admin = $this->admin();
        $list = $this->actingAs($admin)->getJson('/api/admin/orders')->assertOk()->json('data');

        $this->assertSame($disputed->id, $list[0]['id']);                 // litige en premier
        $this->assertSame($paid->id, $list[1]['id']);
        $this->assertCount(3, $list);                                     // la commande annulée est masquée
        $this->assertArrayNotHasKey('delivery_pin', $list[0]);            // jamais le PIN
        $this->assertSame('Article non conforme aux photos', $list[0]['dispute_reason']);
        $this->assertNotEmpty($list[0]['buyer']['email']);                // coordonnées visibles pour trancher

        $this->assertCount(1, $this->actingAs($admin)->getJson('/api/admin/orders?status=completed')->json('data'));
        $this->assertCount(1, $this->actingAs($admin)->getJson('/api/admin/orders?attention=1')->json('data'));
        $this->assertCount(1, $this->actingAs($admin)->getJson('/api/admin/orders?status=cancelled')->json('data'));
        $this->assertCount(1, $this->actingAs($admin)->getJson('/api/admin/orders?q='.urlencode($completed->item->title))->json('data'));
    }

    public function test_admin_can_refund_a_disputed_order_and_it_is_audited(): void
    {
        $this->fakePaystack();
        $order = $this->order('disputed', ['dispute_reason' => "Le vendeur ne s'est pas présenté"]);
        $admin = $this->admin();

        $this->actingAs($admin)->postJson("/api/admin/orders/{$order->id}/refund", ['note' => 'Vendeur absent, remboursement'])
            ->assertOk()->assertJsonPath('data.status', 'refunded');

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/refund') && $r['transaction'] === $order->paystack_reference);
        $this->assertSame('available', $order->item->fresh()->status);
        $this->assertStringContainsString('Vendeur absent', $order->fresh()->resolution_note);
        $this->assertDatabaseHas('admin_audit_logs', ['admin_id' => $admin->id, 'action' => 'order.refund', 'target_id' => $order->id]);
    }

    public function test_admin_decides_on_a_seller_cancellation_request(): void
    {
        $this->fakePaystack();
        $requested = ['cancellation_requested_at' => now(), 'cancellation_reason' => "L'article est cassé"];
        $toRefund = $this->order('paid_in_escrow', $requested);
        $toDecline = $this->order('paid_in_escrow', $requested);
        $this->order('paid_in_escrow');
        $admin = $this->admin();

        $stats = $this->actingAs($admin)->getJson('/api/admin/stats')->json('data');
        $this->assertSame(2, $stats['attention']['cancellation_requests']);

        $list = $this->actingAs($admin)->getJson('/api/admin/orders?cancellation=1')->assertOk()->json('data');
        $this->assertCount(2, $list);
        $this->assertSame("L'article est cassé", $list[0]['cancellation_reason']);

        $this->actingAs($admin)->postJson("/api/admin/orders/{$toDecline->id}/decline-cancellation", [])->assertUnprocessable();
        $this->actingAs($admin)->postJson("/api/admin/orders/{$toDecline->id}/decline-cancellation", ['note' => 'Aucune preuve'])
            ->assertOk()->assertJsonPath('data.cancellation_requested_at', null);
        $this->assertSame('paid_in_escrow', $toDecline->fresh()->status);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'order.decline_cancellation', 'target_id' => $toDecline->id]);
        $this->actingAs($admin)->postJson("/api/admin/orders/{$toDecline->id}/decline-cancellation", ['note' => 'Encore'])->assertUnprocessable();

        $this->actingAs($admin)->postJson("/api/admin/orders/{$toRefund->id}/refund", ['note' => 'Demande justifiée'])
            ->assertOk()->assertJsonPath('data.status', 'refunded');
        $this->assertSame(0, $this->actingAs($admin)->getJson('/api/admin/stats')->json('data.attention.cancellation_requests'));
    }

    public function test_failed_refunds_are_surfaced_to_the_admin(): void
    {
        $failed = $this->order('refunded', ['payment_provider' => 'feexpay', 'refund_reference' => 'payout-9', 'refund_status' => 'failed']);
        $this->order('refunded', ['refund_reference' => 'payout-10', 'refund_status' => 'successful']);
        $admin = $this->admin();

        $this->assertSame(1, $this->actingAs($admin)->getJson('/api/admin/stats')->json('data.attention.failed_refunds'));
        $list = $this->actingAs($admin)->getJson('/api/admin/orders?refund_failed=1')->assertOk()->json('data');
        $this->assertSame([$failed->id], array_column($list, 'id'));
        $this->assertSame('failed', $list[0]['refund_status']);
        $this->assertCount(1, $this->actingAs($admin)->getJson('/api/admin/orders?attention=1')->json('data'));
    }

    public function test_admin_can_refund_less_than_the_total_paid(): void
    {
        $this->fakePaystack();
        $order = $this->order('paid_in_escrow');
        $admin = $this->admin();

        $this->actingAs($admin)->postJson("/api/admin/orders/{$order->id}/refund", ['note' => 'Frais déduits', 'amount' => 0])->assertUnprocessable();
        $this->actingAs($admin)->postJson("/api/admin/orders/{$order->id}/refund", ['note' => 'Frais déduits', 'amount' => 99999])->assertUnprocessable(); // plus que le total payé

        $this->actingAs($admin)->postJson("/api/admin/orders/{$order->id}/refund", ['note' => 'Frais du réseau déduits', 'amount' => 10300])
            ->assertOk()->assertJsonPath('data.status', 'refunded')->assertJsonPath('data.refunded_amount', '10300.00');

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/refund') && $r['amount'] === 1030000);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'order.refund', 'target_id' => $order->id]);
        $this->assertSame('available', $order->item->fresh()->status);
    }

    public function test_a_full_refund_sends_no_amount_and_records_the_total(): void
    {
        $this->fakePaystack();
        $order = $this->order('paid_in_escrow');

        $this->actingAs($this->admin())->postJson("/api/admin/orders/{$order->id}/refund", ['note' => 'Remboursement complet'])->assertOk()
            ->assertJsonPath('data.refunded_amount', '10800.00');

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/refund') && ! isset($r['amount']));
    }

    public function test_failed_payments_are_listed_and_counted_for_the_admin(): void
    {
        $failed = $this->order('cancelled', ['resolution_note' => 'feexpay_payment_failed']);
        $this->order('refunded', ['resolution_note' => 'duplicate_payment']);
        $this->order('refunded', ['resolution_note' => 'admin_refund: Vendeur absent']);   // décision admin : pas un incident de paiement
        $this->order('completed');
        $admin = $this->admin();

        $this->assertSame(2, $this->actingAs($admin)->getJson('/api/admin/stats')->json('data.attention.payment_issues'));
        $list = $this->actingAs($admin)->getJson('/api/admin/orders?payment_issue=1')->assertOk()->json('data');
        $this->assertCount(2, $list);                                   // la commande annulée suite à l'échec est visible
        $this->assertContains($failed->id, array_column($list, 'id'));
    }

    public function test_admin_can_release_a_disputed_order_and_the_seller_is_paid(): void
    {
        $order = $this->order('disputed');
        $admin = $this->admin();

        $this->actingAs($admin)->postJson("/api/admin/orders/{$order->id}/release", ['note' => "Remise confirmée par l'acheteur"])
            ->assertOk()->assertJsonPath('data.status', 'completed');

        $this->assertSame('sold', $order->item->fresh()->status);
        $this->assertSame('10000.00', User::find($order->seller_id)->wallet_balance);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'order.release', 'target_id' => $order->id]);
    }

    public function test_money_decisions_need_a_reason_and_cannot_be_repeated(): void
    {
        $this->fakePaystack();
        $order = $this->order('disputed');
        $admin = $this->admin();

        $this->actingAs($admin)->postJson("/api/admin/orders/{$order->id}/refund", [])->assertUnprocessable()->assertJsonValidationErrors(['note']);
        $this->actingAs($admin)->postJson("/api/admin/orders/{$order->id}/refund", ['note' => 'Décision'])->assertOk();

        // déjà remboursée : ni second remboursement, ni validation
        $this->actingAs($admin)->postJson("/api/admin/orders/{$order->id}/refund", ['note' => 'Encore'])->assertUnprocessable();
        $this->actingAs($admin)->postJson("/api/admin/orders/{$order->id}/release", ['note' => 'Aussi'])->assertUnprocessable();

        $this->assertSame(1, Http::recorded(fn (HttpRequest $r) => str_ends_with($r->url(), '/refund'))->count());
        $this->assertSame('0.00', User::find($order->seller_id)->wallet_balance);
    }

    public function test_a_failed_admin_refund_changes_nothing(): void
    {
        Http::fake(['api.paystack.co/refund' => Http::response(['status' => false, 'message' => 'down'], 500)]);
        $order = $this->order('paid_in_escrow');

        $this->actingAs($this->admin())->postJson("/api/admin/orders/{$order->id}/refund", ['note' => 'Test'])->assertStatus(502);

        $this->assertSame('paid_in_escrow', $order->fresh()->status);
        $this->assertSame('reserved', $order->item->fresh()->status);
        $this->assertDatabaseCount('admin_audit_logs', 0); // pas de trace d'une décision qui n'a pas eu lieu
    }

    public function test_admin_can_unlock_a_locked_pin(): void
    {
        $order = $this->order('paid_in_escrow', ['pin_attempts' => 0, 'pin_locked_until' => now()->addMinutes(30)]);

        $this->actingAs($this->admin())->getJson("/api/admin/orders/{$order->id}")->assertJsonPath('data.pin_locked', true);
        $this->actingAs($this->admin())->postJson("/api/admin/orders/{$order->id}/unlock-pin")->assertOk()->assertJsonPath('data.pin_locked', false);
    }

    // ---------- Utilisateurs ----------

    public function test_admin_lists_and_searches_users(): void
    {
        User::factory()->create(['full_name' => 'Awa Koné', 'email' => 'awa@example.com']);
        User::factory()->create(['full_name' => 'Kouamé Yao']);
        $admin = $this->admin();

        $this->assertCount(1, $this->actingAs($admin)->getJson('/api/admin/users?q=awa')->json('data'));
        $this->assertCount(3, $this->actingAs($admin)->getJson('/api/admin/users')->json('data'));
        $this->assertArrayNotHasKey('password_hash', $this->actingAs($admin)->getJson('/api/admin/users')->json('data.0'));
    }

    public function test_blocking_a_user_revokes_access_and_login(): void
    {
        $admin = $this->admin();
        $victim = User::factory()->create(['email' => 'victime@example.com']);
        $token = $victim->createToken('mobile')->plainTextToken;

        $this->actingAs($admin)->postJson("/api/admin/users/{$victim->id}/block", ['reason' => 'Arnaque signalée'])
            ->assertOk()->assertJsonPath('data.blocked_at', fn ($v) => $v !== null);

        $this->assertSame(0, $victim->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/auth/me')->assertUnauthorized(); // le jeton ne marche plus

        $this->postJson('/api/auth/login', ['email' => 'victime@example.com', 'password' => 'password'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email']);

        // un compte suspendu qui aurait encore une session ne peut rien faire
        $this->actingAs($victim->fresh())->getJson('/api/feed')->assertForbidden();

        $this->actingAs($admin)->postJson("/api/admin/users/{$victim->id}/unblock")->assertOk();
        $this->postJson('/api/auth/login', ['email' => 'victime@example.com', 'password' => 'password'])->assertOk();
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'user.block', 'target_id' => $victim->id]);
    }

    public function test_admins_cannot_be_blocked_and_a_reason_is_required(): void
    {
        $admin = $this->admin();
        $other = $this->admin();

        $this->actingAs($admin)->postJson("/api/admin/users/{$other->id}/block", ['reason' => 'Test'])->assertUnprocessable();
        $this->actingAs($admin)->postJson('/api/admin/users/'.User::factory()->create()->id.'/block', [])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
    }

    // ---------- Articles ----------

    public function test_admin_can_remove_an_item_but_not_one_with_a_paid_order(): void
    {
        $admin = $this->admin();
        $bad = Item::factory()->create();
        $paid = $this->order('paid_in_escrow')->item;

        $this->actingAs($admin)->deleteJson("/api/admin/items/{$bad->id}", ['reason' => 'Contenu inapproprié'])->assertOk();
        $this->assertDatabaseMissing('items', ['id' => $bad->id]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'item.remove', 'target_id' => $bad->id]);

        $this->actingAs($admin)->deleteJson("/api/admin/items/{$paid->id}", ['reason' => 'Test'])->assertUnprocessable();
        $this->assertDatabaseHas('items', ['id' => $paid->id]);

        $this->actingAs($admin)->deleteJson('/api/admin/items/'.Item::factory()->create()->id, [])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
    }

    public function test_admin_lists_items_with_filters(): void
    {
        Item::factory()->create(['title' => 'Veste en jean', 'status' => 'available']);
        Item::factory()->create(['title' => 'Sac cuir', 'status' => 'sold']);
        $admin = $this->admin();

        $this->assertCount(1, $this->actingAs($admin)->getJson('/api/admin/items?status=sold')->json('data'));
        $this->assertCount(1, $this->actingAs($admin)->getJson('/api/admin/items?q=jean')->json('data'));
    }

    // ---------- Collections et catégories ----------

    public function test_admin_manages_explore_collections(): void
    {
        $admin = $this->admin();
        $category = Category::factory()->create();

        $created = $this->actingAs($admin)->postJson('/api/admin/collections', [
            'title' => 'Soldes de fin d’année', 'banner_image_url' => 'https://example.com/b.webp', 'theme_color' => '#01195f',
            'filter_rules' => ['max_price' => 5000, 'category_ids' => [$category->id], 'tags' => ['promo']], 'is_featured' => true,
        ])->assertCreated()->assertJsonPath('data.slug', 'soldes-de-fin-dannee')->json('data');

        // slug unique : un doublon reçoit un suffixe
        $this->actingAs($admin)->postJson('/api/admin/collections', [
            'title' => 'Soldes de fin d’année', 'banner_image_url' => 'https://example.com/b.webp', 'filter_rules' => ['max_price' => 1000],
        ])->assertCreated()->assertJsonPath('data.slug', 'soldes-de-fin-dannee-2');

        // elle apparaît dans l'écran Explore des utilisateurs tant qu'elle est à la une
        $viewer = User::factory()->create();
        $this->actingAs($viewer)->getJson('/api/explore')->assertJsonCount(1, 'featured_collections');

        $this->actingAs($admin)->patchJson("/api/admin/collections/{$created['id']}", ['is_featured' => false, 'subtitle' => 'Jusqu’au 31'])
            ->assertOk()->assertJsonPath('data.is_featured', false)->assertJsonPath('data.subtitle', 'Jusqu’au 31');
        $this->actingAs($viewer)->getJson('/api/explore')->assertJsonCount(0, 'featured_collections');

        $this->actingAs($admin)->deleteJson("/api/admin/collections/{$created['id']}")->assertOk();
        $this->assertDatabaseMissing('discovery_collections', ['id' => $created['id']]);
    }

    public function test_collection_validation(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->postJson('/api/admin/collections', [])->assertUnprocessable()->assertJsonValidationErrors(['title', 'banner_image_url', 'filter_rules']);
        $this->actingAs($admin)->postJson('/api/admin/collections', [
            'title' => 'X', 'banner_image_url' => 'pas-une-url', 'theme_color' => 'rouge', 'filter_rules' => ['category_ids' => [999999], 'conditions' => ['cassé']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['banner_image_url', 'theme_color', 'filter_rules.category_ids.0', 'filter_rules.conditions.0']);
    }

    public function test_admin_manages_categories_and_hides_inactive_ones_from_users(): void
    {
        $admin = $this->admin();
        $visible = Category::factory()->create(['name' => 'Beauté']);

        $this->actingAs($admin)->postJson('/api/admin/categories', ['name' => 'Jouets & Jeux'])->assertCreated()->assertJsonPath('data.slug', 'jouets-jeux');
        $this->actingAs($admin)->patchJson("/api/admin/categories/{$visible->id}", ['is_active' => false, 'sort_order' => 5])->assertOk();

        $names = collect($this->actingAs(User::factory()->create())->getJson('/api/explore')->json('categories'))->pluck('name')->all();
        $this->assertNotContains('Beauté', $names);
        $this->assertContains('Jouets & Jeux', $names);

        // l'administrateur, lui, voit tout avec le nombre d'articles
        $all = $this->actingAs($admin)->getJson('/api/admin/categories')->json('data');
        $this->assertCount(2, $all);
        $this->assertArrayHasKey('items_count', $all[0]);
    }

    public function test_audit_log_lists_decisions_most_recent_first(): void
    {
        $admin = $this->admin();
        AdminAuditLog::record($admin, 'user.block', 'user', 'abc', ['reason' => 'x']);
        $this->travel(1)->minutes();
        AdminAuditLog::record($admin, 'order.refund', 'order', 'def');

        $log = $this->actingAs($admin)->getJson('/api/admin/audit')->assertOk()->json('data');

        $this->assertSame('order.refund', $log[0]['action']);
        $this->assertSame($admin->full_name, $log[0]['admin']);
    }

    public function test_admin_creates_edits_and_reads_items(): void
    {
        $admin = $this->admin();
        $category = Category::factory()->create();
        $payload = [
            'category_id' => $category->id, 'title' => 'Sneakers officielles', 'price' => 15000, 'condition' => 'new_with_tags',
            'city' => 'Abidjan', 'tags' => ['Nike', 'nike', ' sneakers '], 'images' => [['public_id' => "flipit/items/{$admin->id}/p1"]],
        ];

        $this->actingAs(User::factory()->create())->postJson('/api/admin/items', $payload)->assertForbidden();

        $id = $this->actingAs($admin)->postJson('/api/admin/items', $payload)->assertCreated()
            ->assertJsonPath('data.seller.id', $admin->id)->assertJsonPath('data.tags', ['nike', 'sneakers'])->json('data.id');
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'item.create', 'target_id' => $id]);

        // Un article d'un autre vendeur, même réservé : l'administrateur peut le corriger
        $theirs = Item::factory()->create(['status' => 'reserved', 'price' => 8000, 'images' => [['public_id' => 'flipit/items/other/keep', 'thumb_url' => 't', 'full_url' => 'f']]]);
        $this->actingAs($admin)->getJson("/api/admin/items/{$theirs->id}")->assertOk()->assertJsonPath('data.id', $theirs->id);

        $this->actingAs($admin)->patchJson("/api/admin/items/{$theirs->id}", [
            'title' => 'Titre corrigé', 'price' => 9000,
            // photo existante conservée + nouvelle photo de l'administrateur
            'images' => [['public_id' => 'flipit/items/other/keep'], ['public_id' => "flipit/items/{$admin->id}/new1"]],
        ])->assertOk()->assertJsonPath('data.title', 'Titre corrigé')->assertJsonCount(2, 'data.images')->assertJsonPath('data.status', 'reserved');
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'item.update', 'target_id' => $theirs->id]);

        // Une photo qui n'est ni déjà sur l'article ni dans le dossier de l'administrateur est refusée
        $this->actingAs($admin)->patchJson("/api/admin/items/{$theirs->id}", ['images' => [['public_id' => 'flipit/items/intrus/x']]])
            ->assertUnprocessable()->assertJsonValidationErrors(['images.0.public_id']);
        $this->actingAs($admin)->patchJson("/api/admin/items/{$theirs->id}", ['price' => 0])->assertUnprocessable()->assertJsonValidationErrors(['price']);
    }
}

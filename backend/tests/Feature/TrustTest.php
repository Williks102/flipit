<?php

namespace Tests\Feature;

use App\Models\AdminAuditLog;
use App\Models\Item;
use App\Models\Order;
use App\Models\Report;
use App\Models\Review;
use App\Models\User;
use App\Models\Withdrawal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Confiance et conformité : signalements, avis, vérification du vendeur, conditions d'utilisation, suppression du compte. */
class TrustTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        return $admin;
    }

    private function completedOrder(): Order
    {
        $item = Item::factory()->create(['price' => 10000, 'status' => 'sold']);

        return Order::create([
            'item_id' => $item->id, 'buyer_id' => User::factory()->create()->id, 'seller_id' => $item->seller_id,
            'item_price' => 10000, 'buyer_protection_fee' => 800, 'total_paid' => 10800, 'status' => 'completed',
            'delivery_pin' => '4821', 'paystack_reference' => 'flip-'.fake()->unique()->lexify('????????'),
        ]);
    }

    // ---------- Conditions d'utilisation ----------

    public function test_registration_requires_accepting_the_terms_and_records_the_version(): void
    {
        $payload = ['full_name' => 'Awa Koné', 'email' => 'awa@example.com', 'phone' => '+2250700000000', 'password' => 'motdepasse123'];

        $this->postJson('/api/auth/register', $payload)->assertUnprocessable()->assertJsonValidationErrors(['accept_terms']);
        $this->postJson('/api/auth/register', $payload + ['accept_terms' => true])->assertCreated();

        $user = User::where('email', 'awa@example.com')->first();
        $this->assertSame(config('flipit.terms_version'), $user->terms_version);
        $this->assertNotNull($user->terms_accepted_at);
    }

    // ---------- Signalements ----------

    public function test_a_user_can_report_an_item_once_and_admins_are_alerted_in_the_queue(): void
    {
        $item = Item::factory()->create();
        $reporter = User::factory()->create();

        $this->actingAs($reporter)->postJson('/api/reports', ['target_type' => 'item', 'target_id' => $item->id, 'reason' => 'scam', 'details' => 'Demande de paiement hors application'])->assertCreated();
        $this->actingAs($reporter)->postJson('/api/reports', ['target_type' => 'item', 'target_id' => $item->id, 'reason' => 'scam'])->assertOk();   // déjà signalé

        $this->assertSame(1, Report::count());
        $list = $this->actingAs($this->admin())->getJson('/api/admin/reports')->assertOk()->json('data');
        $this->assertCount(1, $list);
        $this->assertSame($item->title, $list[0]['target']['label']);
        $this->assertSame('Arnaque ou tentative de fraude', $list[0]['reason_label']);
        $this->assertSame(1, $this->actingAs($this->admin())->getJson('/api/admin/stats')->json('data.attention.open_reports'));
    }

    public function test_reports_are_validated_and_you_cannot_report_yourself(): void
    {
        $seller = User::factory()->create();
        $item = Item::factory()->create(['seller_id' => $seller->id]);
        $other = User::factory()->create();

        $this->actingAs($seller)->postJson('/api/reports', ['target_type' => 'item', 'target_id' => $item->id, 'reason' => 'scam'])->assertUnprocessable();
        $this->actingAs($seller)->postJson('/api/reports', ['target_type' => 'user', 'target_id' => $seller->id, 'reason' => 'scam'])->assertUnprocessable();
        $this->actingAs($other)->postJson('/api/reports', ['target_type' => 'item', 'target_id' => $item->id, 'reason' => 'inconnu'])->assertUnprocessable();
        $this->actingAs($other)->postJson('/api/reports', ['target_type' => 'item', 'target_id' => '00000000-0000-4000-8000-000000000000', 'reason' => 'scam'])->assertNotFound();
    }

    public function test_reporting_requires_authentication(): void
    {
        $this->postJson('/api/reports', [])->assertUnauthorized();
    }

    public function test_admin_closes_a_report_with_a_note_and_it_is_audited(): void
    {
        $reporter = User::factory()->create();
        $target = User::factory()->create();
        $this->actingAs($reporter)->postJson('/api/reports', ['target_type' => 'user', 'target_id' => $target->id, 'reason' => 'harassment'])->assertCreated();
        $report = Report::first();
        $admin = $this->admin();

        $this->actingAs($admin)->postJson("/api/admin/reports/{$report->id}/handle", ['status' => 'resolved'])->assertUnprocessable();
        $this->actingAs($admin)->postJson("/api/admin/reports/{$report->id}/handle", ['status' => 'resolved', 'note' => 'Compte suspendu'])
            ->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->actingAs($admin)->postJson("/api/admin/reports/{$report->id}/handle", ['status' => 'dismissed', 'note' => 'Encore'])->assertUnprocessable();

        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'report.resolved', 'target_id' => $report->id]);
        $this->assertCount(0, $this->actingAs($admin)->getJson('/api/admin/reports')->json('data'));
        $this->assertCount(1, $this->actingAs($admin)->getJson('/api/admin/reports?status=resolved')->json('data'));
        $this->actingAs(User::factory()->create())->getJson('/api/admin/reports')->assertForbidden();
    }

    // ---------- Avis ----------

    public function test_buyer_and_seller_can_each_review_a_completed_sale_once_and_ratings_are_updated(): void
    {
        $order = $this->completedOrder();
        $buyer = User::find($order->buyer_id);
        $seller = User::find($order->seller_id);

        $this->actingAs($buyer)->postJson("/api/orders/{$order->id}/review", ['rating' => 4, 'comment' => 'Vendeur ponctuel'])->assertCreated();
        $this->actingAs($buyer)->postJson("/api/orders/{$order->id}/review", ['rating' => 1])->assertUnprocessable();   // une seule fois
        $this->actingAs($seller)->postJson("/api/orders/{$order->id}/review", ['rating' => 5])->assertCreated();

        $this->assertSame('4.0', $seller->fresh()->rating);
        $this->assertSame(1, $seller->fresh()->reviews_count);
        $this->assertSame('5.0', $buyer->fresh()->rating);

        // la moyenne se recalcule avec un second avis
        $second = $this->completedOrder();
        $second->update(['seller_id' => $seller->id]);
        $this->actingAs(User::find($second->buyer_id))->postJson("/api/orders/{$second->id}/review", ['rating' => 5])->assertCreated();
        $this->assertSame('4.5', $seller->fresh()->rating);
        $this->assertSame(2, $seller->fresh()->reviews_count);

        $this->actingAs($buyer)->getJson("/api/orders/{$order->id}")->assertJsonPath('data.my_review.rating', 4);
    }

    public function test_reviews_are_restricted_to_participants_of_completed_sales(): void
    {
        $order = $this->completedOrder();
        $pending = $this->completedOrder();
        $pending->update(['status' => 'paid_in_escrow']);

        $this->actingAs(User::factory()->create())->postJson("/api/orders/{$order->id}/review", ['rating' => 3])->assertForbidden();
        $this->actingAs(User::find($pending->buyer_id))->postJson("/api/orders/{$pending->id}/review", ['rating' => 3])->assertUnprocessable();
        $this->actingAs(User::find($order->buyer_id))->postJson("/api/orders/{$order->id}/review", ['rating' => 6])->assertUnprocessable();
        $this->actingAs(User::find($order->buyer_id))->postJson("/api/orders/{$order->id}/review", [])->assertUnprocessable();
    }

    public function test_public_profile_lists_reviews_and_the_verified_badge(): void
    {
        $order = $this->completedOrder();
        $seller = User::find($order->seller_id);
        $seller->forceFill(['verification_status' => 'approved'])->save();
        $this->actingAs(User::find($order->buyer_id))->postJson("/api/orders/{$order->id}/review", ['rating' => 5, 'comment' => 'Parfait'])->assertCreated();

        $this->actingAs(User::factory()->create())->getJson("/api/users/{$seller->id}/reviews")->assertOk()
            ->assertJsonPath('data.user.is_verified', true)
            ->assertJsonPath('data.user.reviews_count', 1)
            ->assertJsonPath('data.reviews.0.comment', 'Parfait')
            ->assertJsonMissingPath('data.user.email');
    }

    // ---------- Vérification du vendeur ----------

    private function cloudinary(): void
    {
        config(['services.cloudinary.cloud_name' => 'demo', 'services.cloudinary.api_key' => 'key', 'services.cloudinary.api_secret' => 'secret']);
    }

    public function test_identity_upload_is_signed_as_private(): void
    {
        $this->cloudinary();
        $user = User::factory()->create();

        $signature = $this->actingAs($user)->postJson('/api/uploads/signature', ['purpose' => 'identity'])->assertOk()->json();

        $this->assertSame('authenticated', $signature['type']);
        $this->assertSame("flipit/ids/{$user->id}", $signature['folder']);
        $this->assertSame(sha1("folder=flipit/ids/{$user->id}&timestamp={$signature['timestamp']}&type=authenticatedsecret"), $signature['signature']);
    }

    public function test_seller_requests_verification_and_admin_approves_it(): void
    {
        $this->cloudinary();
        Http::fake(['api.cloudinary.com/*' => Http::response(['result' => 'ok'])]);
        $seller = User::factory()->create();
        $admin = $this->admin();

        // la pièce doit se trouver dans le dossier privé du vendeur
        $this->actingAs($seller)->postJson('/api/me/verification', ['document_id' => 'flipit/ids/autre/abc'])->assertUnprocessable();
        $this->actingAs($seller)->postJson('/api/me/verification', ['document_id' => "flipit/ids/{$seller->id}/piece1"])->assertCreated()
            ->assertJsonPath('user.verification_status', 'pending')->assertJsonMissingPath('user.verification_document_id');
        $this->actingAs($seller)->postJson('/api/me/verification', ['document_id' => "flipit/ids/{$seller->id}/piece2"])->assertUnprocessable();

        $this->assertSame(1, $this->actingAs($admin)->getJson('/api/admin/stats')->json('data.attention.pending_verifications'));
        $url = $this->actingAs($admin)->getJson("/api/admin/verifications/{$seller->id}/document")->assertOk()->json('data.url');
        $this->assertStringStartsWith('https://res.cloudinary.com/demo/image/authenticated/s--', $url);
        $this->assertStringEndsWith("/flipit/ids/{$seller->id}/piece1.jpg", $url);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'verification.view_document', 'target_id' => $seller->id]);

        $this->actingAs($admin)->postJson("/api/admin/verifications/{$seller->id}/approve")->assertOk()->assertJsonPath('data.verification_status', 'approved');

        $seller->refresh();
        $this->assertTrue($seller->is_verified);
        $this->assertNull($seller->verification_document_id);   // la pièce n'est pas conservée
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/image/destroy') && $r['public_id'] === "flipit/ids/{$seller->id}/piece1" && $r['type'] === 'authenticated');

        $item = Item::factory()->create(['seller_id' => $seller->id]);
        $this->actingAs(User::factory()->create())->getJson("/api/items/{$item->id}")->assertJsonPath('data.seller.is_verified', true);
        $this->actingAs($admin)->postJson("/api/admin/verifications/{$seller->id}/approve")->assertUnprocessable();
    }

    public function test_a_rejected_verification_needs_a_reason_and_can_be_resubmitted(): void
    {
        $this->cloudinary();
        Http::fake();
        $seller = User::factory()->create();
        $admin = $this->admin();
        $this->actingAs($seller)->postJson('/api/me/verification', ['document_id' => "flipit/ids/{$seller->id}/p1"])->assertCreated();

        $this->actingAs($admin)->postJson("/api/admin/verifications/{$seller->id}/reject", [])->assertUnprocessable();
        $this->actingAs($admin)->postJson("/api/admin/verifications/{$seller->id}/reject", ['reason' => 'Photo floue'])->assertOk();
        $this->assertFalse($seller->fresh()->is_verified);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'verification.reject', 'target_id' => $seller->id]);

        $this->actingAs($seller->fresh())->postJson('/api/me/verification', ['document_id' => "flipit/ids/{$seller->id}/p2"])->assertCreated();
        $this->actingAs(User::factory()->create())->getJson('/api/admin/verifications')->assertForbidden();
    }

    // ---------- Suppression du compte ----------

    public function test_account_deletion_anonymises_the_user_and_removes_their_items(): void
    {
        $user = User::factory()->create(['wallet_balance' => 0]);
        $free = Item::factory()->create(['seller_id' => $user->id]);
        $token = $user->createToken('mobile')->plainTextToken;

        $this->actingAs($user)->deleteJson('/api/auth/me', ['password' => 'mauvais'])->assertUnprocessable();
        $this->actingAs($user)->deleteJson('/api/auth/me', ['password' => 'password'])->assertOk();

        $user->refresh();
        $this->assertNotNull($user->deleted_at);
        $this->assertSame('Compte supprimé', $user->full_name);
        $this->assertStringEndsWith('@deleted.flipit.invalid', $user->email);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseMissing('items', ['id' => $free->id]);
        $this->postJson('/api/auth/login', ['email' => 'jean@example.com', 'password' => 'password'])->assertUnprocessable();
        $this->assertNotEmpty($token);
    }

    public function test_account_deletion_is_refused_while_money_or_a_sale_is_pending(): void
    {
        $withMoney = User::factory()->create(['wallet_balance' => 2000]);
        $this->actingAs($withMoney)->deleteJson('/api/auth/me', ['password' => 'password'])->assertUnprocessable();

        $withWithdrawal = User::factory()->create(['wallet_balance' => 0]);
        Withdrawal::create(['user_id' => $withWithdrawal->id, 'amount' => 5000, 'currency' => 'XOF', 'method' => 'wave', 'phone' => '+2250700000000', 'status' => 'requested']);
        $this->actingAs($withWithdrawal)->deleteJson('/api/auth/me', ['password' => 'password'])->assertUnprocessable();

        $order = $this->completedOrder();
        $order->update(['status' => 'paid_in_escrow']);
        $this->actingAs(User::find($order->buyer_id))->deleteJson('/api/auth/me', ['password' => 'password'])->assertUnprocessable();
        $this->actingAs(User::find($order->seller_id))->deleteJson('/api/auth/me', ['password' => 'password'])->assertUnprocessable();

        $this->actingAs($this->admin())->deleteJson('/api/auth/me', ['password' => 'password'])->assertUnprocessable();
        $this->assertNull($withMoney->fresh()->deleted_at);
    }

    public function test_a_deleted_account_keeps_completed_orders_but_its_items_leave_the_marketplace(): void
    {
        $order = $this->completedOrder();
        $seller = User::find($order->seller_id);
        $seller->update(['wallet_balance' => 0]);
        $kept = Item::factory()->create(['seller_id' => $seller->id, 'status' => 'available']);

        $this->actingAs($seller)->deleteJson('/api/auth/me', ['password' => 'password'])->assertOk();

        $this->assertDatabaseHas('orders', ['id' => $order->id]);                 // conservée
        $this->assertDatabaseMissing('items', ['id' => $kept->id]);               // sans vente : supprimé
        $this->assertSame('sold', Item::find($order->item_id)->status);
        $this->actingAs(User::factory()->create())->getJson("/api/users/{$seller->id}/reviews")->assertNotFound();
    }
}

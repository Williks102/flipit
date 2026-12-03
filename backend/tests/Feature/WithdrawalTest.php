<?php

namespace Tests\Feature;

use App\Models\AdminAuditLog;
use App\Models\User;
use App\Models\Withdrawal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WithdrawalTest extends TestCase
{
    use RefreshDatabase;

    private function seller(int $balance = 20000): User
    {
        return User::factory()->create(['wallet_balance' => $balance]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        return $admin;
    }

    private function request(User $user, array $override = [])
    {
        return $this->actingAs($user)->postJson('/api/withdrawals', $override + ['amount' => 5000, 'method' => 'orange_money', 'phone' => '+2250707070707']);
    }

    public function test_withdrawals_require_authentication(): void
    {
        $this->getJson('/api/withdrawals')->assertUnauthorized();
        $this->postJson('/api/withdrawals', [])->assertUnauthorized();
    }

    public function test_requesting_a_withdrawal_reserves_the_amount(): void
    {
        $seller = $this->seller();

        $this->request($seller)->assertCreated()->assertJsonPath('data.status', 'requested')->assertJsonPath('data.method_label', 'Orange Money');

        $this->assertSame('15000.00', $seller->fresh()->wallet_balance);
        $this->actingAs($seller)->getJson('/api/withdrawals')->assertOk()
            ->assertJsonPath('meta.balance', '15000.00')->assertJsonPath('meta.min_withdrawal', 1000)->assertJsonCount(1, 'data')->assertJsonCount(4, 'meta.methods');
    }

    public function test_amount_rules(): void
    {
        $seller = $this->seller(3000);

        $this->request($seller, ['amount' => 500])->assertUnprocessable()->assertJsonValidationErrors(['amount']);       // sous le minimum
        $this->request($seller, ['amount' => 3500])->assertUnprocessable()->assertJsonValidationErrors(['amount']);      // plus que le solde
        $this->request($seller, ['method' => 'paypal'])->assertUnprocessable()->assertJsonValidationErrors(['method']);
        $this->request($seller, ['phone' => '12'])->assertUnprocessable()->assertJsonValidationErrors(['phone']);
        $this->request($seller, ['amount' => 'beaucoup'])->assertUnprocessable()->assertJsonValidationErrors(['amount']);
        $this->assertSame('3000.00', $seller->fresh()->wallet_balance);

        $this->request($seller, ['amount' => 3000])->assertCreated();   // tout retirer est permis
        $this->assertSame('0.00', $seller->fresh()->wallet_balance);
    }

    public function test_only_one_open_request_at_a_time(): void
    {
        $seller = $this->seller();
        $this->request($seller)->assertCreated();
        $this->request($seller, ['amount' => 2000])->assertUnprocessable()->assertJsonValidationErrors(['amount']);
        $this->assertSame(1, Withdrawal::count());
        $this->assertSame('15000.00', $seller->fresh()->wallet_balance);
    }

    public function test_seller_can_cancel_and_gets_the_money_back_once(): void
    {
        $seller = $this->seller();
        $id = $this->request($seller)->json('data.id');

        $this->actingAs($seller)->postJson("/api/withdrawals/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame('20000.00', $seller->fresh()->wallet_balance);

        // pas de double remboursement
        $this->actingAs($seller)->postJson("/api/withdrawals/{$id}/cancel")->assertUnprocessable();
        $this->assertSame('20000.00', $seller->fresh()->wallet_balance);

        // et il peut refaire une demande
        $this->request($seller)->assertCreated();
    }

    public function test_nobody_else_can_cancel_my_withdrawal(): void
    {
        $seller = $this->seller();
        $id = $this->request($seller)->json('data.id');

        $this->actingAs($this->seller())->postJson("/api/withdrawals/{$id}/cancel")->assertNotFound();
        $this->assertSame('requested', Withdrawal::find($id)->status);
    }

    public function test_admin_routes_are_closed_to_regular_users(): void
    {
        $seller = $this->seller();
        $id = $this->request($seller)->json('data.id');

        $this->actingAs($seller)->getJson('/api/admin/withdrawals')->assertForbidden();
        $this->actingAs($seller)->postJson("/api/admin/withdrawals/{$id}/pay")->assertForbidden();
        $this->actingAs($seller)->postJson("/api/admin/withdrawals/{$id}/reject", ['reason' => 'x y z'])->assertForbidden();
    }

    public function test_admin_lists_pays_and_audits(): void
    {
        $admin = $this->admin();
        $seller = $this->seller();
        $id = $this->request($seller)->json('data.id');

        $this->actingAs($admin)->getJson('/api/admin/withdrawals?status=requested')->assertOk()
            ->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.user.email', $seller->email)->assertJsonPath('data.0.phone', '+2250707070707');

        $this->actingAs($admin)->postJson("/api/admin/withdrawals/{$id}/pay", ['reference' => 'OM-123456'])->assertOk()
            ->assertJsonPath('data.status', 'paid')->assertJsonPath('data.reference', 'OM-123456');
        $this->assertSame('15000.00', $seller->fresh()->wallet_balance);   // déjà débité : rien de plus
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'withdrawal.pay', 'target_id' => $id]);

        // une demande payée ne se rembourse pas ni ne se repaie
        $this->actingAs($admin)->postJson("/api/admin/withdrawals/{$id}/pay")->assertUnprocessable();
        $this->actingAs($admin)->postJson("/api/admin/withdrawals/{$id}/reject", ['reason' => 'Trop tard'])->assertUnprocessable();
        $this->actingAs($seller)->postJson("/api/withdrawals/{$id}/cancel")->assertUnprocessable();
        $this->assertSame('15000.00', $seller->fresh()->wallet_balance);
    }

    public function test_admin_rejection_needs_a_reason_and_returns_the_money(): void
    {
        $admin = $this->admin();
        $seller = $this->seller();
        $id = $this->request($seller)->json('data.id');

        $this->actingAs($admin)->postJson("/api/admin/withdrawals/{$id}/reject", [])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->actingAs($admin)->postJson("/api/admin/withdrawals/{$id}/reject", ['reason' => 'Numéro incorrect'])->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.note', 'Numéro incorrect');

        $this->assertSame('20000.00', $seller->fresh()->wallet_balance);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'withdrawal.reject', 'target_id' => $id]);
        $this->actingAs($admin)->postJson("/api/admin/withdrawals/{$id}/reject", ['reason' => 'Encore'])->assertUnprocessable();
        $this->assertSame('20000.00', $seller->fresh()->wallet_balance);
    }

    public function test_wallet_can_never_go_negative(): void
    {
        $seller = $this->seller(100);

        $this->expectException(\Illuminate\Database\QueryException::class);
        $seller->decrement('wallet_balance', 500);
    }

    public function test_dashboard_counts_pending_withdrawals(): void
    {
        $admin = $this->admin();
        $this->request($this->seller())->assertCreated();

        $this->actingAs($admin)->getJson('/api/admin/stats')->assertOk()->assertJsonPath('data.attention.pending_withdrawals', 1);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Order;
use App\Models\User;
use App\Models\Withdrawal;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    /** Chiffres clés et points d'attention pour le tableau de bord. */
    public function stats(): JsonResponse
    {
        $stuckSince = now()->subDays((int) config('flipit.stuck_order_days'));
        $held = Order::REFUNDABLE_STATUSES; // argent détenu par la plateforme

        $ordersByStatus = Order::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $itemsByStatus = Item::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return response()->json(['data' => [
            'users' => [
                'total' => User::count(),
                'new_last_7_days' => User::where('created_at', '>=', now()->subDays(7))->count(),
                'blocked' => User::whereNotNull('blocked_at')->count(),
            ],
            'items' => [
                'available' => (int) ($itemsByStatus['available'] ?? 0),
                'reserved' => (int) ($itemsByStatus['reserved'] ?? 0),
                'sold' => (int) ($itemsByStatus['sold'] ?? 0),
            ],
            'orders' => collect(['pending_payment', 'paid_in_escrow', 'shipped', 'delivered', 'completed', 'disputed', 'refunded'])
                ->mapWithKeys(fn ($status) => [$status => (int) ($ordersByStatus[$status] ?? 0)])
                ->all(),
            'money' => [
                'currency' => config('flipit.currency'),
                // argent payé par les acheteurs et pas encore libéré ni remboursé
                'in_escrow' => (int) round((float) Order::whereIn('status', $held)->sum('total_paid')),
                // volume des ventes abouties et frais de protection acheteur encaissés par la plateforme
                'sales_volume' => (int) round((float) Order::where('status', 'completed')->sum('item_price')),
                'platform_fees' => (int) round((float) Order::where('status', 'completed')->sum('buyer_protection_fee')),
                // ce que la plateforme doit aux vendeurs (soldes des portefeuilles)
                'sellers_wallets' => (int) round((float) User::sum('wallet_balance')),
            ],
            'attention' => [
                'disputed_orders' => (int) ($ordersByStatus['disputed'] ?? 0),
                'stuck_orders' => Order::where('status', 'paid_in_escrow')->where('created_at', '<', $stuckSince)->count(),
                'cancellation_requests' => Order::whereNotNull('cancellation_requested_at')->whereIn('status', Order::AWAITING_HANDOVER_STATUSES)->count(),
                'payment_issues' => Order::whereIn('resolution_note', Order::PAYMENT_ISSUE_NOTES)->where('created_at', '>=', now()->subDays(7))->count(),
                'failed_refunds' => Order::where('refund_status', 'failed')->count(),
                'open_reports' => \App\Models\Report::where('status', 'open')->count(),
                'pending_verifications' => User::where('verification_status', 'pending')->count(),
                'pending_withdrawals' => Withdrawal::where('status', 'requested')->count(),
                'stuck_after_days' => (int) config('flipit.stuck_order_days'),
            ],
        ]]);
    }
}

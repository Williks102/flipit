<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Withdrawal;
use App\Services\WithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WithdrawalAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $params = $request->validate(['status' => ['sometimes', Rule::in(['requested', 'paid', 'rejected', 'cancelled'])]]);

        $page = Withdrawal::with('user:id,full_name,email,phone,wallet_balance')
            ->when($params['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            // les demandes à payer d'abord (les plus anciennes en tête), puis l'historique récent
            ->orderByRaw("case when status = 'requested' then 0 else 1 end")
            ->orderByRaw("case when status = 'requested' then created_at end asc")
            ->orderByDesc('created_at')
            ->paginate(20);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Withdrawal $w) => $w->toApiArray(withUser: true))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function pay(Request $request, Withdrawal $withdrawal, WithdrawalService $service): JsonResponse
    {
        $data = $request->validate(['reference' => ['nullable', 'string', 'max:100']]);
        $paid = $service->markPaid($withdrawal, $request->user(), $data['reference'] ?? null);
        AdminAuditLog::record($request->user(), 'withdrawal.pay', 'withdrawal', $paid->id, ['amount' => $paid->amount, 'method' => $paid->method, 'reference' => $paid->reference]);

        return response()->json(['data' => $paid->toApiArray(withUser: true)]);
    }

    public function reject(Request $request, Withdrawal $withdrawal, WithdrawalService $service): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']], ['reason.required' => 'Indiquez la raison du refus.']);
        $rejected = $service->reject($withdrawal, $request->user(), $data['reason']);
        AdminAuditLog::record($request->user(), 'withdrawal.reject', 'withdrawal', $rejected->id, ['amount' => $rejected->amount, 'reason' => $data['reason']]);

        return response()->json(['data' => $rejected->toApiArray(withUser: true)]);
    }
}

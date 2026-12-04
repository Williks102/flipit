<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Item;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $params = $request->validate(['status' => ['sometimes', Rule::in(['open', 'resolved', 'dismissed'])]]);

        $page = Report::with('reporter:id,full_name,email')
            ->where('status', $params['status'] ?? 'open')
            ->oldest('created_at')
            ->paginate(20);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Report $r) => $this->present($r))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** Clôture un signalement : « resolved » (mesure prise) ou « dismissed » (sans suite). La mesure elle-même (retrait, suspension) se fait sur l'article ou l'utilisateur. */
    public function handle(Request $request, Report $report): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['resolved', 'dismissed'])],
            'note' => ['required', 'string', 'min:3', 'max:200'],
        ], ['note.required' => 'Indiquez la décision prise.']);

        if ($report->status !== 'open') {
            return response()->json(['message' => 'Ce signalement est déjà clôturé.'], 422);
        }

        $report->update(['status' => $data['status'], 'handled_note' => $data['note'], 'handled_by' => $request->user()->id, 'handled_at' => now()]);
        AdminAuditLog::record($request->user(), 'report.'.$data['status'], 'report', $report->id, ['note' => $data['note']]);

        return response()->json(['data' => $this->present($report->fresh('reporter'))]);
    }

    private function present(Report $report): array
    {
        $target = null;
        if ($report->target_type === 'item') {
            $item = Item::with('seller:id,full_name')->find($report->target_id);
            $target = $item ? ['id' => $item->id, 'label' => $item->title, 'owner_id' => $item->seller_id, 'owner_name' => $item->seller?->full_name] : null;
        } else {
            $user = User::find($report->target_id);
            $target = $user ? ['id' => $user->id, 'label' => $user->full_name, 'owner_id' => $user->id, 'owner_name' => $user->full_name] : null;
        }

        return [
            'id' => $report->id,
            'status' => $report->status,
            'target_type' => $report->target_type,
            'target' => $target,
            'reason' => $report->reason,
            'reason_label' => Report::REASONS[$report->reason] ?? $report->reason,
            'details' => $report->details,
            'reporter' => $report->reporter?->only(['id', 'full_name', 'email']),
            'handled_note' => $report->handled_note,
            'created_at' => $report->created_at,
            'handled_at' => $report->handled_at,
        ];
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use Illuminate\Http\JsonResponse;

class AuditController extends Controller
{
    /** Les 100 dernières décisions de l'administrateur (remboursements, suspensions, retraits…). */
    public function index(): JsonResponse
    {
        $logs = AdminAuditLog::query()->with('admin:id,full_name')->latest('created_at')->limit(100)->get();

        return response()->json(['data' => $logs->map(fn (AdminAuditLog $l) => [
            'id' => $l->id,
            'admin' => $l->admin?->full_name,
            'action' => $l->action,
            'target_type' => $l->target_type,
            'target_id' => $l->target_id,
            'details' => $l->details,
            'created_at' => $l->created_at,
        ])->all()]);
    }
}

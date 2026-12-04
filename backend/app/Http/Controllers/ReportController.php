<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\Report;
use App\Models\User;
use App\Services\AdminAlerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    /** Signale un article ou un utilisateur. Un seul signalement ouvert par personne et par cible. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'target_type' => ['required', Rule::in(['item', 'user'])],
            'target_id' => ['required', 'uuid'],
            'reason' => ['required', Rule::in(array_keys(Report::REASONS))],
            'details' => ['nullable', 'string', 'max:500'],
        ], [
            'reason.required' => 'Choisissez un motif.',
            'reason.in' => "Ce motif n'existe pas.",
            'details.max' => 'Le message est trop long (500 caractères maximum).',
        ]);

        $user = $request->user();

        $ownerId = $data['target_type'] === 'item'
            ? Item::whereKey($data['target_id'])->value('seller_id')
            : User::whereKey($data['target_id'])->value('id');

        if (! $ownerId) {
            return response()->json(['message' => "Cet élément n'existe pas."], 404);
        }
        if ($ownerId === $user->id) {
            return response()->json(['message' => 'Vous ne pouvez pas signaler votre propre compte ou vos propres articles.'], 422);
        }

        $existing = Report::where('reporter_id', $user->id)->where('target_type', $data['target_type'])
            ->where('target_id', $data['target_id'])->where('status', 'open')->exists();

        if ($existing) {
            return response()->json(['message' => 'Vous avez déjà signalé cet élément : notre équipe l’examine.'], 200);
        }

        Report::create($data + ['reporter_id' => $user->id]);
        AdminAlerts::push('Nouveau signalement', Report::REASONS[$data['reason']], 'admin_reports');

        return response()->json(['message' => 'Merci, votre signalement a été transmis à notre équipe.'], 201);
    }
}

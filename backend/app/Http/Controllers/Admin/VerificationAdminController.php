<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\User;
use App\Services\CloudinaryService;
use App\Services\PushNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VerificationAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $params = $request->validate(['status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected'])]]);

        $page = User::query()
            ->where('verification_status', $params['status'] ?? 'pending')
            ->oldest('verification_submitted_at')
            ->paginate(20);

        return response()->json([
            'data' => $page->getCollection()->map(fn (User $u) => $this->present($u))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** Lien de consultation de la pièce d'identité (signé, réservé aux administrateurs ; la consultation est journalisée). */
    public function document(Request $request, User $user, CloudinaryService $cloudinary): JsonResponse
    {
        if ($user->verification_status !== 'pending' || blank($user->verification_document_id)) {
            return response()->json(['message' => "Il n'y a pas de pièce à examiner."], 404);
        }

        AdminAuditLog::record($request->user(), 'verification.view_document', 'user', $user->id);

        return response()->json(['data' => ['url' => $cloudinary->signedIdentityUrl($user->verification_document_id)]]);
    }

    public function approve(Request $request, User $user, CloudinaryService $cloudinary): JsonResponse
    {
        return $this->decide($request, $user, $cloudinary, 'approved');
    }

    public function reject(Request $request, User $user, CloudinaryService $cloudinary): JsonResponse
    {
        $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']], ['reason.required' => 'Indiquez la raison du refus : le vendeur la verra.']);

        return $this->decide($request, $user, $cloudinary, 'rejected');
    }

    private function decide(Request $request, User $user, CloudinaryService $cloudinary, string $status): JsonResponse
    {
        if ($user->verification_status !== 'pending') {
            return response()->json(['message' => "Cette demande n'est plus en attente."], 422);
        }

        $reason = $status === 'rejected' ? (string) $request->input('reason') : null;
        $documentId = $user->verification_document_id;

        $user->forceFill([
            'verification_status' => $status,
            'verified_at' => $status === 'approved' ? now() : null,
            'verification_note' => $reason,
            'verification_document_id' => null, // la pièce n'est pas conservée après la décision
        ])->save();

        // La pièce d'identité est supprimée chez Cloudinary dès la décision prise
        if ($documentId) {
            $cloudinary->destroyIdentity($documentId);
        }

        AdminAuditLog::record($request->user(), $status === 'approved' ? 'verification.approve' : 'verification.reject', 'user', $user->id, array_filter(['reason' => $reason]));

        app(PushNotifier::class)->dispatchTo($user->id, "Flip'it • Vérification", $status === 'approved'
            ? 'Votre compte est vérifié : le badge apparaît sur vos articles.'
            : "Votre demande n'a pas été acceptée : {$reason}", ['screen' => 'profile']);

        return response()->json(['data' => $this->present($user->fresh())]);
    }

    private function present(User $user): array
    {
        return [
            'id' => $user->id,
            'full_name' => $user->full_name,
            'email' => $user->email,
            'phone' => $user->phone,
            'verification_status' => $user->verification_status,
            'submitted_at' => $user->verification_submitted_at,
            'verified_at' => $user->verified_at,
            'items_count' => $user->items()->count(),
        ];
    }
}

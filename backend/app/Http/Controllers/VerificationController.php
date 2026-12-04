<?php

namespace App\Http\Controllers;

use App\Services\AdminAlerts;
use App\Services\CloudinaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VerificationController extends Controller
{
    /** Le vendeur envoie sa pièce d'identité (photo déjà envoyée à Cloudinary en livraison privée) pour obtenir le badge « vérifié ». */
    public function store(Request $request, CloudinaryService $cloudinary): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate(['document_id' => ['required', 'string', 'max:200', 'regex:'.$cloudinary->identityPublicIdPattern($user->id)]], [
            'document_id.required' => "Ajoutez la photo de votre pièce d'identité.",
            'document_id.regex' => 'Cette photo ne peut pas être utilisée.',
        ]);

        if (in_array($user->verification_status, ['pending', 'approved'], true)) {
            return response()->json(['message' => $user->verification_status === 'approved'
                ? 'Votre compte est déjà vérifié.'
                : 'Votre demande est déjà en cours d’examen.'], 422);
        }

        $user->forceFill([
            'verification_status' => 'pending',
            'verification_document_id' => $data['document_id'],
            'verification_submitted_at' => now(),
            'verification_note' => null,
        ])->save();

        AdminAlerts::push('Vérification à traiter', "{$user->full_name} demande le badge « vérifié ».", 'admin_verifications');

        return response()->json(['user' => $user->fresh()], 201);
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\CloudinaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class UploadController extends Controller
{
    /** Signature d'upload Cloudinary pour le dossier du vendeur connecté. */
    public function signature(Request $request, CloudinaryService $cloudinary): JsonResponse
    {
        if (! $cloudinary->isConfigured()) {
            // Visible dans les logs de Render : on y lit quelles variables manquent (jamais leur valeur)
            Log::error('Cloudinary non configuré : variables manquantes', ['manquantes' => $cloudinary->missingConfig()]);

            return response()->json(['message' => "L'envoi de photos n'est pas disponible pour le moment."], 503);
        }

        // purpose=identity : pièce d'identité du vérificateur, envoyée en livraison privée (« authenticated »)
        if ($request->input('purpose') === 'identity') {
            return response()->json($cloudinary->signIdentityUpload($request->user()->id));
        }

        return response()->json($cloudinary->signUpload($request->user()->id));
    }
}

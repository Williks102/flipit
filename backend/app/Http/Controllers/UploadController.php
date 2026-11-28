<?php

namespace App\Http\Controllers;

use App\Services\CloudinaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UploadController extends Controller
{
    /** Signature d'upload Cloudinary pour le dossier du vendeur connecté. */
    public function signature(Request $request, CloudinaryService $cloudinary): JsonResponse
    {
        if (! $cloudinary->isConfigured()) {
            return response()->json(['message' => "L'envoi de photos n'est pas disponible pour le moment."], 503);
        }

        return response()->json($cloudinary->signUpload($request->user()->id));
    }
}

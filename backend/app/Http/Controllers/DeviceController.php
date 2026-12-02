<?php

namespace App\Http\Controllers;

use App\Models\DeviceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceController extends Controller
{
    /** Enregistre (ou transfère à l'utilisateur courant) le jeton push de ce téléphone. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:512', 'regex:/^\S+$/'],
            'platform' => ['nullable', 'in:android'],
        ], [
            'token.required' => 'Le jeton de notification est obligatoire.',
            'token.regex' => 'Le jeton de notification est invalide.',
            'token.min' => 'Le jeton de notification est invalide.',
            'token.max' => 'Le jeton de notification est invalide.',
        ]);

        DeviceToken::updateOrCreate(
            ['token' => $data['token']],
            ['user_id' => $request->user()->id, 'platform' => $data['platform'] ?? null, 'last_seen_at' => now()],
        );

        return response()->json(['message' => 'Notifications activées.'], 201);
    }

    /** Retire le jeton (déconnexion) : ce téléphone ne reçoit plus les notifications de ce compte. */
    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:255']]);
        DeviceToken::where('token', $data['token'])->where('user_id', $request->user()->id)->delete();

        return response()->json(['message' => 'Notifications désactivées.']);
    }
}

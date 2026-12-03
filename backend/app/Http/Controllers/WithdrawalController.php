<?php

namespace App\Http\Controllers;

use App\Models\Withdrawal;
use App\Services\WithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WithdrawalController extends Controller
{
    /** Historique des retraits du vendeur + règles utiles à l'écran (solde, minimum, moyens de paiement). */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'data' => Withdrawal::where('user_id', $user->id)->latest('created_at')->limit(50)->get()->map->toApiArray()->all(),
            'meta' => [
                'balance' => $user->fresh()->wallet_balance,
                'min_withdrawal' => (int) config('flipit.min_withdrawal'),
                'currency' => config('flipit.currency'),
                'methods' => collect(Withdrawal::METHODS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
            ],
        ]);
    }

    public function store(Request $request, WithdrawalService $service): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:99999999'],
            'method' => ['required', Rule::in(array_keys(Withdrawal::METHODS))],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9 ]{8,16}$/'],
        ], [
            'amount.required' => 'Indiquez le montant à retirer.',
            'amount.integer' => 'Le montant doit être un nombre entier.',
            'method.required' => 'Choisissez où recevoir l’argent.',
            'method.in' => 'Moyen de paiement inconnu.',
            'phone.required' => 'Indiquez le numéro qui recevra l’argent.',
            'phone.regex' => 'Numéro invalide (8 à 15 chiffres, avec ou sans +).',
        ]);

        $withdrawal = $service->request($request->user(), (int) $data['amount'], $data['method'], preg_replace('/\s+/', '', $data['phone']));

        return response()->json(['data' => $withdrawal->toApiArray()], 201);
    }

    public function cancel(Request $request, Withdrawal $withdrawal, WithdrawalService $service): JsonResponse
    {
        // Une demande qui n'est pas la sienne n'existe pas pour lui
        abort_unless($withdrawal->user_id === $request->user()->id, 404);

        return response()->json(['data' => $service->cancel($withdrawal, $request->user())->toApiArray()]);
    }
}

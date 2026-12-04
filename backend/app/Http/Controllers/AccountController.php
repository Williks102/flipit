<?php

namespace App\Http\Controllers;

use App\Models\DeviceToken;
use App\Models\Item;
use App\Models\Order;
use App\Models\Withdrawal;
use App\Services\CloudinaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    /**
     * Suppression du compte à la demande de la personne. Les données personnelles sont anonymisées ; les commandes
     * terminées sont conservées (obligations comptables) mais ne mènent plus à aucune identité.
     * Refusée tant qu'il reste de l'argent ou une vente en cours.
     */
    public function destroy(Request $request, CloudinaryService $cloudinary): JsonResponse
    {
        $request->validate(['password' => ['required', 'string']], ['password.required' => 'Saisissez votre mot de passe pour confirmer.']);
        $user = $request->user();

        if (! Hash::check($request->input('password'), $user->password_hash)) {
            throw ValidationException::withMessages(['password' => ['Mot de passe incorrect.']]);
        }

        if ($user->is_admin) {
            return response()->json(['message' => "Un compte administrateur ne peut pas être supprimé depuis l'application."], 422);
        }

        $problem = $this->blocker($user);
        if ($problem) {
            return response()->json(['message' => $problem], 422);
        }

        $documentId = $user->verification_document_id;

        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            DeviceToken::where('user_id', $user->id)->delete();
            DB::table('swipes')->where('user_id', $user->id)->delete();

            // Articles : supprimés s'ils n'ont aucune vente derrière eux, sinon retirés de la vente
            foreach (Item::where('seller_id', $user->id)->lockForUpdate()->get() as $item) {
                $item->orders()->whereIn('status', ['pending_payment', 'cancelled'])->delete();
                $item->orders()->exists() ? $item->update(['status' => 'sold']) : $item->delete();
            }

            $suffix = Str::lower(Str::random(10));
            $user->forceFill([
                'full_name' => 'Compte supprimé',
                'email' => "deleted-{$suffix}@deleted.flipit.invalid",
                'phone' => 'del-'.$suffix,
                'password_hash' => Str::random(40),
                'avatar_url' => null,
                'commune' => null,
                'verification_status' => 'none',
                'verification_document_id' => null,
                'verification_note' => null,
                'deleted_at' => now(),
            ])->save();
        });

        if ($documentId) {
            $cloudinary->destroyIdentity($documentId);
        }

        return response()->json(['message' => 'Votre compte a été supprimé.']);
    }

    private function blocker($user): ?string
    {
        if ((float) $user->wallet_balance > 0) {
            return 'Retirez d’abord le solde de votre portefeuille avant de supprimer votre compte.';
        }
        if (Withdrawal::where('user_id', $user->id)->where('status', 'requested')->exists()) {
            return 'Une demande de retrait est en cours : attendez qu’elle soit traitée.';
        }
        $open = Order::where(fn ($q) => $q->where('buyer_id', $user->id)->orWhere('seller_id', $user->id))
            ->whereIn('status', Order::REFUNDABLE_STATUSES)->exists();
        if ($open) {
            return 'Vous avez une commande en cours : terminez-la ou attendez son règlement avant de supprimer votre compte.';
        }

        return null;
    }
}

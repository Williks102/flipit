<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReviewController extends Controller
{
    /** L'acheteur et le vendeur d'une vente terminée peuvent chacun noter l'autre, une seule fois. */
    public function store(Request $request, Order $order): JsonResponse
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:300'],
        ], [
            'rating.required' => 'Choisissez une note de 1 à 5.',
            'rating.between' => 'La note doit être comprise entre 1 et 5.',
            'comment.max' => 'Le commentaire est trop long (300 caractères maximum).',
        ]);

        $user = $request->user();

        if (! in_array($user->id, [$order->buyer_id, $order->seller_id], true)) {
            return response()->json(['message' => 'Cette commande ne vous concerne pas.'], 403);
        }
        if ($order->status !== 'completed') {
            return response()->json(['message' => 'Vous pourrez donner votre avis une fois la vente terminée.'], 422);
        }

        $revieweeId = $user->id === $order->buyer_id ? $order->seller_id : $order->buyer_id;

        $review = DB::transaction(function () use ($order, $user, $revieweeId, $data) {
            // Verrou sur la personne notée : deux avis simultanés ne faussent pas sa moyenne
            User::whereKey($revieweeId)->lockForUpdate()->firstOrFail();

            if (Review::where('order_id', $order->id)->where('reviewer_id', $user->id)->exists()) {
                return null;
            }

            $review = Review::create([
                'order_id' => $order->id, 'reviewer_id' => $user->id, 'reviewee_id' => $revieweeId,
                'rating' => $data['rating'], 'comment' => filled($data['comment'] ?? null) ? trim($data['comment']) : null,
            ]);

            $stats = Review::where('reviewee_id', $revieweeId)->selectRaw('count(*) as total, avg(rating) as average')->first();
            User::whereKey($revieweeId)->update(['reviews_count' => (int) $stats->total, 'rating' => round((float) $stats->average, 1)]);

            return $review;
        });

        if (! $review) {
            return response()->json(['message' => 'Vous avez déjà donné votre avis sur cette vente.'], 422);
        }

        return response()->json(['data' => ['rating' => $review->rating, 'comment' => $review->comment]], 201);
    }

    /** Profil public d'un utilisateur : note, nombre d'avis, badge vérifié et derniers avis reçus. */
    public function forUser(User $user): JsonResponse
    {
        if ($user->deleted_at) {
            return response()->json(['message' => 'Ce compte a été supprimé.'], 404);
        }

        $reviews = Review::with('reviewer:id,full_name,avatar_url')
            ->where('reviewee_id', $user->id)->latest('created_at')->limit(30)->get();

        return response()->json(['data' => [
            'user' => [
                'id' => $user->id, 'full_name' => $user->full_name, 'avatar_url' => $user->avatar_url, 'city' => $user->city,
                'rating' => $user->rating, 'reviews_count' => $user->reviews_count, 'is_verified' => $user->is_verified,
                'member_since' => $user->created_at,
            ],
            'reviews' => $reviews->map(fn (Review $r) => [
                'id' => $r->id, 'rating' => $r->rating, 'comment' => $r->comment, 'created_at' => $r->created_at,
                'reviewer' => ['full_name' => $r->reviewer?->full_name, 'avatar_url' => $r->reviewer?->avatar_url],
            ])->all(),
        ]]);
    }
}

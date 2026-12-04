<?php

namespace App\Http\Controllers;

use App\Http\Requests\SwipeRequest;
use App\Http\Resources\ItemResource;
use App\Models\Item;
use App\Models\Swipe;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SwipeController extends Controller
{
    /** Fenêtre pendant laquelle un "pass" peut être annulé (rewind). */
    private const REWIND_WINDOW_MINUTES = 5;

    public function store(SwipeRequest $request): JsonResponse
    {
        $user = $request->user();
        $itemId = $request->validated('item_id');
        $action = $request->validated('action');

        $swipe = DB::transaction(function () use ($user, $itemId, $action) {
            // Verrou sur l'article : sérialise les swipes concurrents et garde likes_count cohérent
            $item = Item::query()->whereKey($itemId)->lockForUpdate()->firstOrFail();

            if ($item->seller_id === $user->id) {
                return null;
            }

            $previous = Swipe::query()
                ->where('user_id', $user->id)
                ->where('item_id', $itemId)
                ->value('action');

            // 'like' et 'super_like' sont tous deux des likes (la wishlist les traite pareil) : passer de l'un
            // à l'autre ne doit pas faire baisser le compteur ni le rang de l'article
            $isLike = fn (?string $a) => in_array($a, ['like', 'super_like'], true);
            $delta = (int) $isLike($action) - (int) $isLike($previous);

            Swipe::upsert(
                [['user_id' => $user->id, 'item_id' => $itemId, 'action' => $action, 'created_at' => now()]],
                ['user_id', 'item_id'],
                ['action', 'created_at'],
            );

            if ($delta !== 0) {
                $item->increment('likes_count', $delta);
            }

            return ['item_id' => $itemId, 'action' => $action];
        });

        if ($swipe === null) {
            return response()->json(['message' => 'Vous ne pouvez pas swiper votre propre article.'], 422);
        }

        return response()->json($swipe, 201);
    }

    /** Rewind : annule le dernier "pass" datant de moins de 5 minutes. */
    public function destroyLast(Request $request): JsonResponse
    {
        $user = $request->user();

        $item = DB::transaction(function () use ($user) {
            $last = Swipe::query()
                ->where('user_id', $user->id)
                ->where('action', 'pass')
                ->where('created_at', '>=', now()->subMinutes(self::REWIND_WINDOW_MINUTES))
                ->orderByDesc('created_at')
                ->lockForUpdate()
                ->first();

            if (! $last) {
                return null;
            }

            Swipe::query()
                ->where('user_id', $user->id)
                ->where('item_id', $last->item_id)
                ->delete();

            return Item::with('seller:id,full_name,rating,reviews_count,verification_status,city,commune,avatar_url')->find($last->item_id);
        });

        if (! $item) {
            return response()->json(['message' => 'Aucun swipe à annuler.'], 404);
        }

        return response()->json(['data' => (new ItemResource($item))->resolve()]);
    }

    /** Wishlist : articles likés (like ou super_like) toujours disponibles. */
    public function wishlist(Request $request): JsonResponse
    {
        $user = $request->user();

        $items = Item::query()
            ->available()
            ->join('swipes', 'swipes.item_id', '=', 'items.id')
            ->where('swipes.user_id', $user->id)
            ->whereIn('swipes.action', ['like', 'super_like'])
            ->orderByDesc('swipes.created_at')
            ->select('items.*')
            ->with('seller:id,full_name,rating,reviews_count,verification_status,city,commune,avatar_url')
            ->limit(100)
            ->get();

        return response()->json(['data' => ItemResource::collection($items)->resolve()]);
    }
}

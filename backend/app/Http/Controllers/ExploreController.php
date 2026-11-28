<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\DiscoveryCollection;
use App\Models\Item;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExploreController extends Controller
{
    /**
     * Écran Explore : collections à la une et arbre des catégories.
     *
     * `available_count` compte les articles que l'utilisateur peut encore swiper
     * (disponibles, pas les siens, pas déjà swipés) : il correspond donc au deck réel.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $collections = DiscoveryCollection::active()
            ->where('is_featured', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'title', 'subtitle', 'slug', 'banner_image_url', 'theme_color']);

        $counts = Item::query()
            ->available()
            ->where('items.seller_id', '!=', $user->id)
            ->whereNotExists(fn ($s) => $s->selectRaw('1')
                ->from('swipes')
                ->whereColumn('swipes.item_id', 'items.id')
                ->where('swipes.user_id', $user->id))
            ->selectRaw('items.category_id, COUNT(*) AS total')
            ->groupBy('items.category_id')
            ->pluck('total', 'category_id');

        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $children = $categories->whereNotNull('parent_id')->groupBy('parent_id');

        $tree = $categories->whereNull('parent_id')->values()->map(function (Category $parent) use ($children, $counts) {
            $subs = ($children[$parent->id] ?? collect())->values()->map(fn (Category $child) => [
                'id' => $child->id,
                'name' => $child->name,
                'slug' => $child->slug,
                'cover_image_url' => $child->cover_image_url,
                'available_count' => (int) ($counts[$child->id] ?? 0),
            ]);

            return [
                'id' => $parent->id,
                'name' => $parent->name,
                'slug' => $parent->slug,
                'cover_image_url' => $parent->cover_image_url,
                // le compteur d'une catégorie inclut celui de ses sous-catégories
                'available_count' => (int) ($counts[$parent->id] ?? 0) + $subs->sum('available_count'),
                'children' => $subs->all(),
            ];
        });

        return response()->json([
            'featured_collections' => $collections,
            'categories' => $tree,
        ]);
    }
}

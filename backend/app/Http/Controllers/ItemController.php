<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreItemRequest;
use App\Http\Requests\UpdateItemRequest;
use App\Http\Resources\ItemResource;
use App\Models\Item;
use App\Services\CloudinaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ItemController extends Controller
{
    public function store(StoreItemRequest $request, CloudinaryService $cloudinary): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $item = Item::create([
            'seller_id' => $user->id,
            'category_id' => $data['category_id'],
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'price' => $data['price'],
            'currency' => 'XOF',
            'condition' => $data['condition'],
            'size' => $data['size'] ?? null,
            'brand' => $data['brand'] ?? null,
            'city' => $data['city'] ?? $user->city,
            'commune' => array_key_exists('commune', $data) ? $data['commune'] : $user->commune,
            'status' => 'available',
            'tags' => $data['tags'] ?? [],
            // URL construites côté serveur à partir des identifiants Cloudinary
            'images' => collect($data['images'])
                ->map(fn ($image) => $cloudinary->imageFor($image['public_id']))
                ->all(),
        ]);

        $item->load('seller:id,full_name,rating,city,commune,avatar_url');

        return response()->json(['data' => (new ItemResource($item))->resolve()], 201);
    }

    public function show(Item $item): JsonResponse
    {
        $item->load('seller:id,full_name,rating,city,commune,avatar_url');

        return response()->json(['data' => (new ItemResource($item))->resolve()]);
    }

    /** Articles du vendeur connecté, tous statuts confondus. */
    public function mine(Request $request): JsonResponse
    {
        $items = Item::query()
            ->where('seller_id', $request->user()->id)
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        return response()->json(['data' => ItemResource::collection($items)->resolve()]);
    }

    public function update(UpdateItemRequest $request, Item $item, CloudinaryService $cloudinary): JsonResponse
    {
        if ($response = $this->denyUnlessEditableBySeller($request, $item)) {
            return $response;
        }

        $data = $request->validated();

        if (isset($data['images'])) {
            $data['images'] = collect($data['images'])
                ->map(fn ($image) => $cloudinary->imageFor($image['public_id']))
                ->all();
        }

        $item->update($data);
        $item->load('seller:id,full_name,rating,city,commune,avatar_url');

        return response()->json(['data' => (new ItemResource($item))->resolve()]);
    }

    public function destroy(Request $request, Item $item): JsonResponse
    {
        if ($response = $this->denyUnlessEditableBySeller($request, $item)) {
            return $response;
        }

        // Les commandes référencent l'article : on ne supprime pas un article qui a une histoire de paiement.
        if ($item->orders()->exists()) {
            return response()->json(['message' => 'Cet article est lié à une commande et ne peut pas être supprimé.'], 422);
        }

        $item->delete();

        return response()->json(['message' => 'Article supprimé.']);
    }

    /** Seul le vendeur modifie son article, et uniquement tant qu'il est disponible. */
    private function denyUnlessEditableBySeller(Request $request, Item $item): ?JsonResponse
    {
        if ($item->seller_id !== $request->user()->id) {
            return response()->json(['message' => "Vous n'êtes pas le vendeur de cet article."], 403);
        }

        if ($item->status !== 'available') {
            return response()->json(['message' => "Cet article n'est plus disponible : il ne peut plus être modifié."], 422);
        }

        return null;
    }
}

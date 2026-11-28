<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreItemRequest;
use App\Http\Resources\ItemResource;
use App\Models\Item;
use App\Services\CloudinaryService;
use Illuminate\Http\JsonResponse;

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
}

<?php

namespace App\Http\Resources;

use App\Services\CloudinaryService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Item */
class ItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'price' => $this->price,
            'currency' => $this->currency,
            'condition' => $this->condition,
            'size' => $this->size,
            'brand' => $this->brand,
            'city' => $this->city,
            'commune' => $this->commune,
            'status' => $this->status,
            'tags' => $this->tags,
            // Les URL sont recalculées depuis l'identifiant Cloudinary : un changement de format de vignette
            // profite aussi aux articles déjà publiés. Les photos externes (démo) restent telles quelles.
            'images' => collect($this->images)->map(function ($image) {
                $cloudinary = app(CloudinaryService::class);

                return isset($image['public_id']) && $cloudinary->owns($image['public_id']) ? $cloudinary->imageFor($image['public_id']) : $image;
            })->all(),
            'likes_count' => $this->likes_count,
            'category_id' => $this->category_id,
            'created_at' => $this->created_at,
            'is_similar' => (bool) ($this->getAttribute('is_similar') ?? false),
            'seller' => $this->whenLoaded('seller', fn () => [
                'id' => $this->seller->id,
                'full_name' => $this->seller->full_name,
                'rating' => $this->seller->rating,
                'reviews_count' => $this->seller->reviews_count,
                'is_verified' => $this->seller->is_verified,
                'city' => $this->seller->city,
                'commune' => $this->seller->commune,
                'avatar_url' => $this->seller->avatar_url,
            ]),
        ];
    }
}

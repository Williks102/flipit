<?php

namespace App\Http\Resources;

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
            'images' => $this->images,
            'likes_count' => $this->likes_count,
            'category_id' => $this->category_id,
            'created_at' => $this->created_at,
            'is_similar' => (bool) ($this->getAttribute('is_similar') ?? false),
            'seller' => $this->whenLoaded('seller', fn () => [
                'id' => $this->seller->id,
                'full_name' => $this->seller->full_name,
                'rating' => $this->seller->rating,
                'city' => $this->seller->city,
                'commune' => $this->seller->commune,
                'avatar_url' => $this->seller->avatar_url,
            ]),
        ];
    }
}

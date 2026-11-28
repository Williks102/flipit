<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class DiscoveryCollection extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'title', 'subtitle', 'slug', 'banner_image_url', 'theme_color',
        'filter_rules', 'is_featured', 'expires_at', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'filter_rules' => 'array',
            'is_featured' => 'boolean',
            'expires_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}

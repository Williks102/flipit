<?php

namespace App\Models;

use App\Casts\PgTextArray;
use Database\Factories\ItemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Item extends Model
{
    /** @use HasFactory<ItemFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'seller_id', 'category_id', 'title', 'description', 'price', 'currency',
        'condition', 'size', 'brand', 'city', 'commune', 'status', 'tags', 'images',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'tags' => PgTextArray::class,
            'images' => 'array',
        ];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('items.status', 'available');
    }
}

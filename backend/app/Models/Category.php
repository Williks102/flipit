<?php

namespace App\Models;

use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['parent_id', 'name', 'slug', 'cover_image_url', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** Identifiants de la catégorie et de ses sous-catégories. */
    public function selfAndChildrenIds(): array
    {
        return static::query()
            ->where('id', $this->id)
            ->orWhere('parent_id', $this->id)
            ->pluck('id')
            ->all();
    }
}

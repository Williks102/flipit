<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Clé primaire composite (user_id, item_id) : on passe par des requêtes
 * (where/upsert/delete) plutôt que par save() sur une instance.
 */
class Swipe extends Model
{
    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $fillable = ['user_id', 'item_id', 'action', 'created_at'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}

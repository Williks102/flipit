<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    use HasUuids;

    protected $fillable = ['conversation_id', 'sender_id', 'type', 'content', 'offer_amount', 'offer_status'];

    protected function casts(): array
    {
        return ['offer_amount' => 'decimal:2'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'conversation_id' => $this->conversation_id,
            'sender_id' => $this->sender_id,
            'type' => $this->type,
            'content' => $this->content,
            'offer_amount' => $this->offer_amount,
            'offer_status' => $this->offer_status,
            'created_at' => $this->created_at,
            // Pour une offre : date de la réponse du vendeur (elle sert à la durée de validité du prix négocié)
            'updated_at' => $this->updated_at,
        ];
    }
}

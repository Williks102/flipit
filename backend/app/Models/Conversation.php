<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    use HasUuids;

    protected $fillable = ['item_id', 'buyer_id', 'seller_id', 'last_message_at', 'buyer_last_read_at', 'seller_last_read_at'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'buyer_last_read_at' => 'datetime', 'seller_last_read_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** Marque la conversation comme lue pour ce participant (jusqu'à maintenant). */
    public function markReadFor(string $userId): void
    {
        $column = $this->buyer_id === $userId ? 'buyer_last_read_at' : 'seller_last_read_at';
        $this->forceFill([$column => now()])->saveQuietly();
    }

    /** Messages de l'AUTRE participant arrivés depuis la dernière lecture de celui-ci. */
    public function unreadFor(string $userId): int
    {
        $readAt = $this->buyer_id === $userId ? $this->buyer_last_read_at : $this->seller_last_read_at;

        return $this->messages()
            ->where('sender_id', '!=', $userId)
            ->when($readAt, fn ($q) => $q->where('created_at', '>', $readAt))
            ->count();
    }

    /**
     * Ajoute `unread_count` à une requête de conversations, en une seule requête SQL
     * (évite de compter message par message pour chaque ligne de la liste).
     */
    public static function scopeWithUnreadFor(\Illuminate\Database\Eloquent\Builder $query, string $userId): \Illuminate\Database\Eloquent\Builder
    {
        return $query->addSelect(['conversations.*', 'unread_count' => Message::query()
            ->selectRaw('count(*)')
            ->whereColumn('messages.conversation_id', 'conversations.id')
            ->where('messages.sender_id', '!=', $userId)
            ->whereRaw(
                "messages.created_at > COALESCE(CASE WHEN conversations.buyer_id = ? THEN conversations.buyer_last_read_at ELSE conversations.seller_last_read_at END, '-infinity'::timestamptz)",
                [$userId],
            ),
        ]);
    }

    public function hasParticipant(string $userId): bool
    {
        return $this->buyer_id === $userId || $this->seller_id === $userId;
    }
}

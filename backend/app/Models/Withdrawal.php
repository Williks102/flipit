<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Withdrawal extends Model
{
    use HasUuids;

    public const METHODS = [
        'orange_money' => 'Orange Money',
        'mtn_momo' => 'MTN MoMo',
        'moov_money' => 'Moov Money',
        'wave' => 'Wave',
    ];

    protected $fillable = ['user_id', 'amount', 'currency', 'method', 'phone', 'status', 'reference', 'note', 'processed_by', 'processed_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'processed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function toApiArray(bool $withUser = false): array
    {
        return [
            'id' => $this->id,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'method' => $this->method,
            'method_label' => self::METHODS[$this->method] ?? $this->method,
            'phone' => $this->phone,
            'status' => $this->status,
            'reference' => $this->reference,
            'note' => $this->note,
            'created_at' => $this->created_at,
            'processed_at' => $this->processed_at,
        ] + ($withUser ? ['user' => $this->user?->only(['id', 'full_name', 'email', 'phone'])] : []);
    }
}

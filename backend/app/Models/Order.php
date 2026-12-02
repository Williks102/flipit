<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends Model
{
    use HasUuids;

    /** Statuts pour lesquels l'argent est (ou a été) détenu par la plateforme. */
    public const PAID_STATUSES = ['paid_in_escrow', 'shipped', 'delivered', 'completed', 'disputed'];

    protected $fillable = [
        'item_id', 'buyer_id', 'seller_id', 'item_price', 'buyer_protection_fee', 'delivery_fee',
        'total_paid', 'status', 'delivery_pin', 'paystack_reference', 'completed_at',
    ];

    protected $hidden = ['delivery_pin'];

    protected function casts(): array
    {
        return [
            'item_price' => 'decimal:2',
            'buyer_protection_fee' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'total_paid' => 'decimal:2',
            'completed_at' => 'datetime',
        ];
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
}

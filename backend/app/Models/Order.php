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
        'pin_attempts', 'pin_locked_until', 'dispute_reason', 'disputed_at', 'resolution_note',
        'payment_provider', 'feexpay_reference', 'payer_phone', 'payer_network', 'refund_reference', 'refund_status',
        'cancellation_requested_at', 'cancellation_reason', 'refunded_amount',
    ];

    /**
     * Motifs (resolution_note) des paiements qui ont mal tourné : prestataire en panne à l'initialisation, paiement refusé,
     * montant inattendu, double paiement, paiement d'une commande annulée ou inconnue. Servent au suivi côté admin.
     */
    public const PAYMENT_ISSUE_NOTES = [
        'paystack_initialize_failed', 'feexpay_initialize_failed', 'feexpay_payment_failed',
        'amount_mismatch', 'duplicate_payment', 'paid_after_cancellation', 'unknown_order',
    ];

    /** Commandes dont l'argent est détenu par la plateforme et qui n'ont pas abouti : elles peuvent être remboursées. */
    public const REFUNDABLE_STATUSES = ['paid_in_escrow', 'shipped', 'delivered', 'disputed'];

    /** Commandes en attente de remise : le vendeur peut saisir le PIN. */
    public const AWAITING_HANDOVER_STATUSES = ['paid_in_escrow', 'shipped', 'delivered'];

    protected $hidden = ['delivery_pin', 'pin_attempts', 'pin_locked_until', 'payer_phone'];

    protected function casts(): array
    {
        return [
            'item_price' => 'decimal:2',
            'buyer_protection_fee' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'total_paid' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'completed_at' => 'datetime',
            'pin_locked_until' => 'datetime',
            'disputed_at' => 'datetime',
            'cancellation_requested_at' => 'datetime',
        ];
    }

    /**
     * La remise peut avoir lieu : commande payée et pas terminée, sans demande d'annulation en cours.
     * Source unique : elle décide à la fois de la saisie du PIN par le vendeur et de l'affichage du PIN à l'acheteur.
     */
    public function isHandoverOpen(): bool
    {
        return in_array($this->status, self::AWAITING_HANDOVER_STATUSES, true) && $this->cancellation_requested_at === null;
    }

    public function reviews(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Review::class);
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

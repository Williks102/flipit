<?php

namespace App\Services;

use App\Exceptions\PaymentGatewayException;
use App\Models\Conversation;
use App\Models\Item;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Règlement d'une commande payée : tous les moyens de sortir du séquestre passent par ici,
 * pour que l'argent, la commande et l'article restent toujours cohérents.
 *
 * - release : la vente aboutit (code PIN saisi, ou décision de l'administrateur) : le vendeur est crédité ;
 * - refund  : la vente n'aboutit pas : l'acheteur est remboursé et l'article est de nouveau en vente.
 */
class OrderSettlement
{
    public function __construct(private readonly OrderPayments $payments) {}

    /**
     * Termine la vente. Doit être appelé sur une commande déjà verrouillée (lockForUpdate) dans une transaction.
     */
    public function completeLocked(Order $locked, ?string $note = null): Order
    {
        $locked->update([
            'status' => 'completed',
            'completed_at' => now(),
            'pin_attempts' => 0,
            'pin_locked_until' => null,
            'resolution_note' => $note,
        ]);
        Item::whereKey($locked->item_id)->lockForUpdate()->update(['status' => 'sold']);
        // Le vendeur reçoit le prix de l'article ; les frais de protection restent à la plateforme
        User::whereKey($locked->seller_id)->increment('wallet_balance', $locked->item_price);

        return $locked;
    }

    /** Décision de l'administrateur : le vendeur est payé sans saisie du PIN. */
    public function release(Order $order, string $note): Order
    {
        return DB::transaction(function () use ($order, $note) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, Order::REFUNDABLE_STATUSES, true)) {
                throw ValidationException::withMessages(['order' => ["Cette commande n'est plus en attente de règlement."]]);
            }

            $this->completeLocked($locked, $note);
            $this->say($locked, 'Vente validée par notre équipe : le vendeur est payé.');

            return $locked;
        });
    }

    /**
     * Rembourse l'acheteur et remet l'article en vente.
     *
     * @throws PaymentGatewayException si le prestataire de paiement refuse : rien n'est alors modifié
     * @throws ValidationException si la commande n'est plus remboursable
     */
    public function refund(Order $order, string $note, string $announcement = "La commande est annulée : l'acheteur est remboursé.", ?int $amount = null): Order
    {
        return DB::transaction(function () use ($order, $note, $announcement, $amount) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, Order::REFUNDABLE_STATUSES, true)) {
                throw ValidationException::withMessages(['order' => ["Cette commande n'est plus en attente de règlement."]]);
            }

            // D'abord le prestataire : si le remboursement échoue, la transaction est annulée et rien ne change
            if ($amount !== null && ($amount < 1 || $amount > (int) round((float) $locked->total_paid))) {
                throw ValidationException::withMessages(['amount' => ['Le montant doit être compris entre 1 et le total payé.']]);
            }

            $attributes = $this->payments->refundPayment($locked, $amount);

            $locked->update($attributes + ['status' => 'refunded', 'resolution_note' => $note]);
            Item::whereKey($locked->item_id)->lockForUpdate()->update(['status' => 'available']);
            $this->say($locked, $announcement);

            return $locked;
        });
    }

    /**
     * Le vendeur demande l'annulation : la commande est gelée (plus de remise) jusqu'à la décision de l'administrateur.
     * Rien n'est remboursé ici.
     *
     * @throws ValidationException si la commande n'est plus en attente de remise ou si une demande est déjà en cours
     */
    public function requestCancellation(Order $order, string $reason): Order
    {
        return DB::transaction(function () use ($order, $reason) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, Order::AWAITING_HANDOVER_STATUSES, true)) {
                throw ValidationException::withMessages(['order' => [$locked->status === 'disputed'
                    ? 'Cette commande est déjà en litige : notre équipe va trancher.'
                    : "Cette commande n'est plus en attente de remise."]]);
            }

            if ($locked->cancellation_requested_at) {
                throw ValidationException::withMessages(['order' => ["Une demande d'annulation est déjà en cours d'examen."]]);
            }

            $locked->update(['cancellation_requested_at' => now(), 'cancellation_reason' => $reason]);
            $this->say($locked, "Le vendeur demande l'annulation de la vente. Notre équipe examine la demande ; la remise est suspendue d'ici là.");

            return $locked;
        });
    }

    /** L'administrateur refuse la demande : la commande est dégelée. */
    public function declineCancellation(Order $order, string $note): Order
    {
        return DB::transaction(function () use ($order, $note) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->cancellation_requested_at || ! in_array($locked->status, Order::AWAITING_HANDOVER_STATUSES, true)) {
                throw ValidationException::withMessages(['order' => ["Il n'y a pas de demande d'annulation en cours sur cette commande."]]);
            }

            $locked->update(['cancellation_requested_at' => null, 'cancellation_reason' => null]);
            $this->say($locked, "Notre équipe a refusé la demande d'annulation : la vente continue. Motif : {$note}");

            return $locked;
        });
    }

    /** Message système dans la conversation de l'article : les deux parties sont informées. */
    private function say(Order $order, string $content): void
    {
        $conversation = Conversation::firstOrCreate(
            ['item_id' => $order->item_id, 'buyer_id' => $order->buyer_id],
            ['seller_id' => $order->seller_id, 'last_message_at' => now()],
        );

        $conversation->messages()->create(['sender_id' => $order->seller_id, 'type' => 'system', 'content' => $content]);
        $conversation->update(['last_message_at' => now()]);

        // Le message est posté au nom du vendeur : l'acheteur est prévenu par le message lui-même, le vendeur ici
        app(PushNotifier::class)->dispatchTo($order->seller_id, "Flip'it", $content, ['conversation_id' => $conversation->id]);
    }
}

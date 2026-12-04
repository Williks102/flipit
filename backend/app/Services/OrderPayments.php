<?php

namespace App\Services;

use App\Exceptions\FeexPayException;
use App\Exceptions\PaymentGatewayException;
use App\Models\Conversation;
use App\Models\Item;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Ce que deviennent une commande et son article quand un paiement est confirmé, et comment on rembourse :
 * logique commune aux webhooks Paystack et FeexPay, pour qu'elles ne divergent jamais.
 */
class OrderPayments
{
    public function __construct(private readonly PaystackService $paystack, private readonly FeexPayService $feexpay) {}

    /**
     * Commande déjà verrouillée, en attente de paiement, montant déjà vérifié : la réserve et réserve l'article.
     *
     * @return array{paid: true}|array{refund: string, order: Order}
     */
    public function markPaidLocked(Order $order): array
    {
        $item = Item::query()->whereKey($order->item_id)->lockForUpdate()->first();

        if ($item && $item->status === 'available') {
            $order->update(['status' => 'paid_in_escrow']);
            $item->update(['status' => 'reserved']);
            $this->notifySeller($order);

            return ['paid' => true];
        }

        // Un autre acheteur a déjà payé cet article : celui-ci doit être remboursé
        return ['refund' => 'duplicate_payment', 'order' => $order];
    }

    /**
     * Rembourse l'acheteur chez le prestataire qui a encaissé. Renvoie les colonnes à enregistrer sur la commande
     * (transfert de remboursement FeexPay) ; lève PaymentGatewayException si le prestataire refuse.
     *
     * @param int|null $amount montant à rembourser (partiel) ; null = le total payé
     * @return array<string, string|int>
     *
     * @throws PaymentGatewayException
     */
    public function refundPayment(Order $order, ?int $amount = null): array
    {
        $refunded = $amount ?? (int) round((float) $order->total_paid);

        if ($order->payment_provider === 'feexpay') {
            return ['refund_reference' => $this->feexpay->refund($order, $refunded), 'refund_status' => 'pending', 'refunded_amount' => $refunded];
        }

        $this->paystack->refund($order->paystack_reference, $amount);

        return ['refunded_amount' => $refunded];
    }

    /**
     * Rapproche une commande FeexPay en attente avec l'état réel chez FeexPay (page de retour, ou webhook perdu).
     *
     * @return string paid|already_processed|pending|failed|amount_mismatch|duplicate|unverifiable|refund_failed|skipped
     */
    public function reconcileFeexPay(Order $order): string
    {
        if ($order->payment_provider !== 'feexpay' || $order->status !== 'pending_payment' || blank($order->feexpay_reference)) {
            return 'skipped';
        }

        try {
            $tx = $this->feexpay->transactionStatus($order->feexpay_reference);
        } catch (FeexPayException $e) {
            Log::warning('FeexPay : statut illisible', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            return 'unverifiable';
        }

        if ($tx['status'] === 'FAILED') {
            Order::whereKey($order->id)->where('status', 'pending_payment')->update(['status' => 'cancelled', 'resolution_note' => 'feexpay_payment_failed']);

            return 'failed';
        }

        if ($tx['status'] !== 'SUCCESSFUL') {
            return 'pending';
        }

        return $this->settleFeexPayPaid($order, $tx['amount']);
    }

    /** Une transaction FeexPay est confirmée réussie, pour ce montant (lu chez FeexPay, jamais dans le webhook). */
    public function settleFeexPayPaid(Order $order, int $paidAmount): string
    {
        $outcome = DB::transaction(function () use ($order, $paidAmount) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->first();

            if (! $locked || $locked->status !== 'pending_payment') {
                return ['done' => 'already_processed'];
            }

            if ($paidAmount !== (int) round((float) $locked->total_paid)) {
                Log::critical('FeexPay : montant inattendu, remboursement', ['order_id' => $locked->id, 'expected' => $locked->total_paid, 'received' => $paidAmount]);

                return ['refund' => 'amount_mismatch', 'order' => $locked];
            }

            return $this->markPaidLocked($locked);
        });

        if (isset($outcome['done'])) {
            return $outcome['done'];
        }

        if (isset($outcome['paid'])) {
            return 'paid';
        }

        try {
            $attributes = $this->refundPayment($outcome['order']);
            Order::whereKey($outcome['order']->id)->where('status', 'pending_payment')
                ->update($attributes + ['status' => 'refunded', 'resolution_note' => $outcome['refund']]);
        } catch (PaymentGatewayException $e) {
            Log::error('Remboursement FeexPay échoué', ['order_id' => $outcome['order']->id, 'cause' => $outcome['refund'], 'error' => $e->getMessage()]);
            AdminAlerts::push('Remboursement échoué', 'Un remboursement automatique FeexPay a échoué : à traiter.', 'admin_payments');

            return 'refund_failed';
        }

        AdminAlerts::push('Paiement remboursé', $outcome['refund'] === 'amount_mismatch' ? 'Un paiement au montant inattendu a été remboursé.' : 'Un double paiement a été remboursé.', 'admin_payments');

        return $outcome['refund'] === 'amount_mismatch' ? 'amount_mismatch' : 'duplicate';
    }

    /** Notifie le vendeur dans la conversation de l'article. */
    public function notifySeller(Order $order): void
    {
        $conversation = Conversation::firstOrCreate(
            ['item_id' => $order->item_id, 'buyer_id' => $order->buyer_id],
            ['seller_id' => $order->seller_id, 'last_message_at' => now()],
        );

        $conversation->messages()->create([
            'sender_id' => $order->buyer_id,
            'type' => 'system',
            'content' => "Paiement reçu : l'article est réservé. Remettez-le à l'acheteur et saisissez le code PIN qu'il vous donne pour recevoir votre paiement.",
        ]);
        $conversation->update(['last_message_at' => now()]);
    }
}

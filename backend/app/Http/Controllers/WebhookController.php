<?php

namespace App\Http\Controllers;

use App\Exceptions\PaystackException;
use App\Models\Conversation;
use App\Models\Item;
use App\Models\Order;
use App\Services\PaystackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Webhook Paystack. La signature HMAC-SHA512 est vérifiée par le middleware
 * `paystack.signature` avant d'arriver ici. Le traitement est idempotent : Paystack rejoue les événements.
 *
 * Règle d'or : un paiement qu'on ne sait pas rattacher à une commande valide est REMBOURSÉ, jamais ignoré
 * en silence (sinon l'acheteur est débité sans commande, sans réservation et sans remboursement).
 */
class WebhookController extends Controller
{
    /** Préfixe des références créées par Flip'it : on ne rembourse jamais un paiement étranger au service. */
    public const REFERENCE_PREFIX = 'flip-';

    public function paystack(Request $request, PaystackService $paystack): JsonResponse
    {
        if ($request->input('event') !== 'charge.success') {
            return response()->json(['received' => true]);
        }

        $reference = (string) $request->input('data.reference');
        $amount = (int) $request->input('data.amount');
        $currency = (string) $request->input('data.currency');

        $outcome = DB::transaction(function () use ($reference, $amount, $currency) {
            $order = Order::query()->where('paystack_reference', $reference)->lockForUpdate()->first();

            if (! $order) {
                // Paiement de notre plateforme sans commande (ex. la commande n'a pas pu être enregistrée) : remboursement
                if (str_starts_with($reference, self::REFERENCE_PREFIX)) {
                    Log::critical('Webhook Paystack : paiement sans commande, remboursement', ['reference' => $reference]);

                    return ['refund' => 'unknown_order'];
                }
                Log::warning('Webhook Paystack : référence étrangère ignorée', ['reference' => $reference]);

                return ['ignore' => true];
            }

            // Commande abandonnée (initialisation échouée) mais payée quand même : remboursement
            if ($order->status === 'cancelled') {
                Log::critical('Webhook Paystack : paiement d\'une commande annulée, remboursement', ['order_id' => $order->id]);

                return ['refund' => 'paid_after_cancellation', 'order' => $order];
            }

            // Déjà traitée (rejeu du webhook) ou déjà réglée
            if ($order->status !== 'pending_payment') {
                return ['ignore' => true];
            }

            // Le montant et la devise payés doivent correspondre exactement à la commande ; sinon on rembourse
            if ($amount !== PaystackService::toSubunit($order->total_paid) || $currency !== config('flipit.currency')) {
                Log::critical('Webhook Paystack : montant ou devise inattendus, remboursement', [
                    'order_id' => $order->id, 'expected' => $order->total_paid, 'received_amount' => $amount, 'currency' => $currency,
                ]);

                return ['refund' => 'amount_mismatch', 'order' => $order];
            }

            $item = Item::query()->whereKey($order->item_id)->lockForUpdate()->first();

            if ($item && $item->status === 'available') {
                $order->update(['status' => 'paid_in_escrow']);
                $item->update(['status' => 'reserved']);
                $this->notifySeller($order);

                return ['paid' => true];
            }

            // Un autre acheteur a déjà payé cet article : celui-ci doit être remboursé
            return ['refund' => 'duplicate_payment', 'order' => $order];
        });

        if (isset($outcome['refund'])) {
            try {
                $paystack->refund($reference);

                if (isset($outcome['order'])) {
                    Order::whereKey($outcome['order']->id)
                        ->whereIn('status', ['pending_payment', 'cancelled'])
                        ->update(['status' => 'refunded', 'resolution_note' => $outcome['refund']]);
                }
            } catch (PaystackException $e) {
                Log::error('Remboursement Paystack échoué', ['reference' => $reference, 'cause' => $outcome['refund'], 'error' => $e->getMessage()]);

                // 500 : Paystack rejouera le webhook, ce qui relancera le remboursement
                return response()->json(['message' => 'Remboursement à réessayer.'], 500);
            }
        }

        return response()->json(['received' => true]);
    }

    /** Notifie le vendeur dans la conversation de l'article. */
    private function notifySeller(Order $order): void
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

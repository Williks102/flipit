<?php

namespace App\Http\Controllers;

use App\Exceptions\PaystackException;
use App\Models\FeexPayDelivery;
use App\Models\Order;
use App\Models\User;
use App\Services\AdminAlerts;
use App\Services\OrderPayments;
use App\Services\PaystackService;
use App\Services\PushNotifier;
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

    public function paystack(Request $request, PaystackService $paystack, OrderPayments $payments): JsonResponse
    {
        if ($request->input('event') !== 'charge.success') {
            return response()->json(['received' => true]);
        }

        $reference = (string) $request->input('data.reference');
        $amount = (int) $request->input('data.amount');
        $currency = (string) $request->input('data.currency');

        $outcome = DB::transaction(function () use ($reference, $amount, $currency, $payments) {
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

            return $payments->markPaidLocked($order);
        });

        if (isset($outcome['refund'])) {
            try {
                $paystack->refund($reference);

                if (isset($outcome['order'])) {
                    Order::whereKey($outcome['order']->id)
                        ->whereIn('status', ['pending_payment', 'cancelled'])
                        ->update(['status' => 'refunded', 'resolution_note' => $outcome['refund']]);
                }

                AdminAlerts::push('Paiement remboursé', 'Un paiement Paystack anormal a été remboursé automatiquement.', 'admin_payments');
            } catch (PaystackException $e) {
                Log::error('Remboursement Paystack échoué', ['reference' => $reference, 'cause' => $outcome['refund'], 'error' => $e->getMessage()]);

                // 500 : Paystack rejouera le webhook, ce qui relancera le remboursement
                return response()->json(['message' => 'Remboursement à réessayer.'], 500);
            }
        }

        return response()->json(['received' => true]);
    }

    /**
     * Webhook FeexPay. La signature (HMAC-SHA256) et la fraîcheur de l'horodatage sont vérifiées par le middleware
     * `feexpay.signature`. Le corps du webhook n'est jamais cru sur parole : l'état réel de la transaction est relu
     * chez FeexPay avant tout effet. Chaque envoi (x-feexpay-delivery-id) n'est appliqué qu'une fois ; un échec
     * côté serveur renvoie 5xx pour que FeexPay réessaie avec le même identifiant.
     */
    public function feexpay(Request $request, OrderPayments $payments): JsonResponse
    {
        $deliveryId = (string) $request->header('x-feexpay-delivery-id');

        if (FeexPayDelivery::query()->whereKey($deliveryId)->exists()) {
            return response()->json(['received' => true, 'duplicate' => true]);
        }

        $event = (string) ($request->header('x-feexpay-event') ?: $request->input('event'));
        $reference = (string) ($request->input('reference') ?: $request->input('data.reference'));

        $failed = false;

        if ($reference !== '' && in_array($event, ['transaction.successful', 'transaction.failed'], true)) {
            $order = Order::query()->where('feexpay_reference', $reference)->first();

            if (! $order) {
                Log::warning('Webhook FeexPay : référence inconnue', ['reference' => $reference]);
            } else {
                // 'unverifiable' et 'refund_failed' : FeexPay doit rejouer l'envoi
                $failed = in_array($payments->reconcileFeexPay($order), ['unverifiable', 'refund_failed'], true);
            }
        } elseif ($reference !== '' && in_array($event, ['payout.successful', 'payout.failed'], true)) {
            $status = $event === 'payout.successful' ? 'successful' : 'failed';
            $updated = Order::query()->where('refund_reference', $reference)->update(['refund_status' => $status]);

            if ($status === 'failed') {
                // L'acheteur n'a pas reçu son remboursement : à traiter à la main
                Log::critical('Remboursement FeexPay échoué : transférer manuellement', ['reference' => $reference, 'orders' => $updated]);

                if ($updated > 0) {
                    User::where('is_admin', true)->pluck('id')->each(fn ($id) => app(PushNotifier::class)->dispatchTo(
                        $id, "Flip'it • Remboursement échoué", "Un remboursement FeexPay n'a pas abouti : à traiter.", ['screen' => 'admin_cancellations'],
                    ));
                }
            }
        }

        if ($failed) {
            return response()->json(['message' => 'Traitement à réessayer.'], 503);
        }

        FeexPayDelivery::query()->insertOrIgnore(['delivery_id' => $deliveryId, 'event' => substr($event, 0, 40), 'created_at' => now()]);

        return response()->json(['received' => true]);
    }
}

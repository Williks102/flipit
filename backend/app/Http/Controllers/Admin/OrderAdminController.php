<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\PaymentGatewayException;
use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Order;
use App\Services\OrderSettlement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderAdminController extends Controller
{
    /** Litiges d'abord, puis commandes payées non remises, puis le reste du plus récent au plus ancien. */
    public function index(Request $request): JsonResponse
    {
        $params = $request->validate([
            'status' => ['sometimes', Rule::in(['pending_payment', 'paid_in_escrow', 'shipped', 'delivered', 'completed', 'disputed', 'refunded', 'cancelled'])],
            'attention' => ['sometimes', 'boolean'],
            'cancellation' => ['sometimes', 'boolean'],
            'refund_failed' => ['sometimes', 'boolean'],
            'payment_issue' => ['sometimes', 'boolean'],
            'q' => ['sometimes', 'string', 'max:100'],
        ]);

        $stuckSince = now()->subDays((int) config('flipit.stuck_order_days'));

        $orders = Order::query()
            ->with(['item:id,title,images', 'buyer:id,full_name,email,phone', 'seller:id,full_name,email,phone'])
            ->when($params['status'] ?? null, fn ($q, $status) => $q->where('status', $status), fn ($q) => $request->boolean('payment_issue') ? $q : $q->where('status', '!=', 'cancelled'))
            ->when($request->boolean('attention'), fn ($q) => $q->where(fn ($w) => $w
                ->where('status', 'disputed')
                ->orWhere(fn ($s) => $s->where('status', 'paid_in_escrow')->where('created_at', '<', $stuckSince))
                ->orWhere(fn ($s) => $s->whereNotNull('cancellation_requested_at')->whereIn('status', Order::AWAITING_HANDOVER_STATUSES))
                ->orWhere('refund_status', 'failed')))
            ->when($request->boolean('cancellation'), fn ($q) => $q->whereNotNull('cancellation_requested_at')->whereIn('status', Order::AWAITING_HANDOVER_STATUSES))
            ->when($request->boolean('payment_issue'), fn ($q) => $q->whereIn('resolution_note', Order::PAYMENT_ISSUE_NOTES)->where('created_at', '>=', now()->subDays(30)))
            ->when($request->boolean('refund_failed'), fn ($q) => $q->where('refund_status', 'failed'))
            ->when($params['q'] ?? null, function ($q, $term) {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';
                $q->where(fn ($w) => $w
                    ->where('paystack_reference', 'ilike', $like)
                    ->orWhereHas('item', fn ($i) => $i->where('title', 'ilike', $like))
                    ->orWhereHas('buyer', fn ($u) => $u->where('full_name', 'ilike', $like)->orWhere('email', 'ilike', $like))
                    ->orWhereHas('seller', fn ($u) => $u->where('full_name', 'ilike', $like)->orWhere('email', 'ilike', $like)));
            })
            ->orderByRaw("CASE WHEN refund_status = 'failed' THEN 0 WHEN status = 'disputed' THEN 1 WHEN cancellation_requested_at IS NOT NULL AND status IN ('paid_in_escrow','shipped','delivered') THEN 2 WHEN status = 'paid_in_escrow' THEN 3 ELSE 4 END")
            ->latest('created_at')
            ->paginate(20);

        return response()->json([
            'data' => $orders->getCollection()->map(fn (Order $o) => $this->present($o))->all(),
            'meta' => ['current_page' => $orders->currentPage(), 'last_page' => $orders->lastPage(), 'total' => $orders->total()],
        ]);
    }

    public function show(Order $order): JsonResponse
    {
        return response()->json(['data' => $this->present($order->load(['item:id,title,images', 'buyer:id,full_name,email,phone', 'seller:id,full_name,email,phone']))]);
    }

    /** Rembourse l'acheteur et remet l'article en vente (litige tranché en faveur de l'acheteur, vendeur absent…). */
    public function refund(Request $request, Order $order, OrderSettlement $settlement): JsonResponse
    {
        $note = $this->note($request);
        $amount = $request->validate(['amount' => ['nullable', 'integer', 'min:1', 'max:99999999']])['amount'] ?? null;

        try {
            $settlement->refund($order, "admin_refund: {$note}", $amount !== null && $amount < (int) round((float) $order->total_paid)
                ? 'Remboursement décidé par notre équipe : l\'acheteur est remboursé de '.number_format($amount, 0, ',', ' ').' FCFA (frais du réseau déduits).'
                : 'Remboursement décidé par notre équipe : l\'acheteur est remboursé.', $amount);
        } catch (PaymentGatewayException $e) {
            Log::error('Remboursement admin échoué', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            return response()->json(['message' => 'Le prestataire de paiement a refusé le remboursement. Rien n\'a été modifié, réessayez.'], 502);
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->validator->errors()->first()], 422);
        }

        AdminAuditLog::record($request->user(), 'order.refund', 'order', $order->id, ['note' => $note, 'amount' => $amount ?? $order->total_paid, 'total_paid' => $order->total_paid]);

        return $this->show($order->fresh());
    }

    /** Refuse la demande d'annulation du vendeur : la commande est dégelée et la vente continue. */
    public function declineCancellation(Request $request, Order $order, OrderSettlement $settlement): JsonResponse
    {
        $note = $this->note($request);

        try {
            $settlement->declineCancellation($order, $note);
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->validator->errors()->first()], 422);
        }

        AdminAuditLog::record($request->user(), 'order.decline_cancellation', 'order', $order->id, ['note' => $note]);

        return $this->show($order->fresh());
    }

    /** Valide la vente sans PIN : le vendeur est payé (litige tranché en faveur du vendeur, PIN perdu…). */
    public function release(Request $request, Order $order, OrderSettlement $settlement): JsonResponse
    {
        $note = $this->note($request);

        try {
            $settlement->release($order, "admin_release: {$note}");
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->validator->errors()->first()], 422);
        }

        AdminAuditLog::record($request->user(), 'order.release', 'order', $order->id, ['note' => $note, 'amount' => $order->item_price]);

        return $this->show($order->fresh());
    }

    /** Débloque la saisie du PIN (vendeur bloqué après 5 essais erronés). */
    public function unlockPin(Request $request, Order $order): JsonResponse
    {
        $order->update(['pin_attempts' => 0, 'pin_locked_until' => null]);

        AdminAuditLog::record($request->user(), 'order.unlock_pin', 'order', $order->id);

        return $this->show($order->fresh());
    }

    private function note(Request $request): string
    {
        return (string) $request->validate(['note' => ['required', 'string', 'min:3', 'max:200']], [
            'note.required' => 'Indiquez la raison de cette décision.',
            'note.min' => 'Indiquez la raison de cette décision (3 caractères minimum).',
        ])['note'];
    }

    private function present(Order $order): array
    {
        $stuck = $order->status === 'paid_in_escrow'
            && $order->created_at->lt(now()->subDays((int) config('flipit.stuck_order_days')));

        return [
            'id' => $order->id,
            'status' => $order->status,
            'is_stuck' => $stuck,
            'item' => ['id' => $order->item->id, 'title' => $order->item->title, 'thumb_url' => $order->item->images[0]['thumb_url'] ?? null],
            // L'administrateur voit les coordonnées des deux parties (pour trancher un litige) mais JAMAIS le code PIN
            'buyer' => $order->buyer?->only(['id', 'full_name', 'email', 'phone']),
            'seller' => $order->seller?->only(['id', 'full_name', 'email', 'phone']),
            'item_price' => $order->item_price,
            'buyer_protection_fee' => $order->buyer_protection_fee,
            'total_paid' => $order->total_paid,
            'currency' => config('flipit.currency'),
            'paystack_reference' => $order->paystack_reference,
            'payment_provider' => $order->payment_provider,
            'dispute_reason' => $order->dispute_reason,
            'disputed_at' => $order->disputed_at,
            'resolution_note' => $order->resolution_note,
            'cancellation_requested_at' => $order->cancellation_requested_at,
            'cancellation_reason' => $order->cancellation_reason,
            'refund_status' => $order->refund_status,
            'refunded_amount' => $order->refunded_amount,
            'pin_locked' => (bool) ($order->pin_locked_until && $order->pin_locked_until->isFuture()),
            'created_at' => $order->created_at,
            'completed_at' => $order->completed_at,
        ];
    }
}

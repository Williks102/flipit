<?php

namespace App\Http\Controllers;

use App\Exceptions\PaystackException;
use App\Models\Conversation;
use App\Models\Item;
use App\Models\Message;
use App\Models\Order;
use App\Services\OrderSettlement;
use App\Services\PaystackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    /**
     * Crée la commande (pending_payment) et initialise la transaction Paystack.
     * L'article n'est PAS réservé ici : il l'est quand le webhook confirme le paiement.
     */
    public function checkout(Request $request, PaystackService $paystack): JsonResponse
    {
        $data = $request->validate(['item_id' => ['required', 'uuid', 'exists:items,id']], [
            'item_id.required' => "L'article est obligatoire.",
            'item_id.exists' => "Cet article n'existe pas.",
        ]);

        $buyer = $request->user();

        $result = DB::transaction(function () use ($data, $buyer) {
            // Verrou : le statut est vérifié sur la ligne bloquée (CLAUDE.md §3.3)
            $item = Item::query()->whereKey($data['item_id'])->lockForUpdate()->firstOrFail();

            if ($item->seller_id === $buyer->id) {
                return ['error' => ['Vous ne pouvez pas acheter votre propre article.', 422]];
            }
            if ($item->status !== 'available') {
                return ['error' => ["Cet article n'est plus disponible.", 409]];
            }

            $amounts = $this->amountsFor($item, $buyer->id);
            $price = $amounts['item_price'];
            $protection = $amounts['buyer_protection_fee'];
            $delivery = $amounts['delivery_fee'];

            $order = Order::create([
                'item_id' => $item->id,
                'buyer_id' => $buyer->id,
                'seller_id' => $item->seller_id,
                'item_price' => $price,
                'buyer_protection_fee' => $protection,
                'delivery_fee' => $delivery,
                'total_paid' => $price + $protection + $delivery,
                'status' => 'pending_payment',
                'delivery_pin' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT),
                'paystack_reference' => 'flip-'.strtolower((string) Str::ulid()),
            ]);

            return ['order' => $order];
        });

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error'][0]], $result['error'][1]);
        }

        /** @var Order $order */
        $order = $result['order'];

        try {
            $transaction = $paystack->initializeTransaction(
                $buyer->email,
                $order->total_paid,
                $order->paystack_reference,
                ['order_id' => $order->id, 'item_id' => $order->item_id],
            );
        } catch (PaystackException $e) {
            Log::error('Paystack initialize failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            // On garde la trace : Paystack a pu créer la transaction même si sa réponse s'est perdue.
            // Si elle est payée un jour, le webhook la rembourse (voir WebhookController).
            $order->update(['status' => 'cancelled', 'resolution_note' => 'paystack_initialize_failed']);

            return response()->json(['message' => 'Le paiement est momentanément indisponible. Réessayez dans un instant.'], 502);
        }

        return response()->json([
            'data' => $this->present($order->load(['item:id,title,images', 'buyer:id,full_name,avatar_url', 'seller:id,full_name,avatar_url']), $buyer->id),
            'authorization_url' => $transaction['authorization_url'],
            'reference' => $order->paystack_reference,
        ], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $orders = Order::query()
            ->with(['item:id,title,images', 'buyer:id,full_name,avatar_url', 'seller:id,full_name,avatar_url'])
            ->where(fn ($q) => $q->where('buyer_id', $userId)->orWhere('seller_id', $userId))
            ->when($request->query('role') === 'buyer', fn ($q) => $q->where('buyer_id', $userId))
            ->when($request->query('role') === 'seller', fn ($q) => $q->where('seller_id', $userId))
            // les commandes abandonnées n'intéressent personne ; une commande jamais payée n'intéresse pas le vendeur
            ->where('status', '!=', 'cancelled')
            ->where(fn ($q) => $q->where('buyer_id', $userId)->orWhere('status', '!=', 'pending_payment'))
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        return response()->json(['data' => $orders->map(fn (Order $o) => $this->present($o, $userId))->all()]);
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        $userId = $request->user()->id;

        if (! in_array($userId, [$order->buyer_id, $order->seller_id], true)) {
            return response()->json(['message' => "Cette commande ne vous concerne pas."], 403);
        }

        return response()->json(['data' => $this->present($order->load(['item:id,title,images', 'buyer:id,full_name,avatar_url', 'seller:id,full_name,avatar_url']), $userId)]);
    }

    /**
     * Le vendeur saisit le code PIN que l'acheteur lui communique à la remise de l'article :
     * la commande est terminée, l'article vendu, et les fonds sont libérés vers son portefeuille.
     *
     * Les essais erronés sont comptés DANS la base, sous le verrou de la commande : des requêtes
     * parallèles passent donc l'une après l'autre et ne peuvent pas dépasser la limite (un PIN n'a que
     * 10 000 combinaisons), et le compteur survit aux redémarrages du serveur.
     */
    public function confirmDelivery(Request $request, Order $order, OrderSettlement $settlement): JsonResponse
    {
        $data = $request->validate(['pin' => ['required', 'digits:4']], [
            'pin.required' => 'Le code PIN est obligatoire.',
            'pin.digits' => 'Le code PIN contient 4 chiffres.',
        ]);

        $user = $request->user();

        if ($order->seller_id !== $user->id) {
            return response()->json(['message' => 'Seul le vendeur peut confirmer la remise.'], 403);
        }

        $maxAttempts = (int) config('flipit.pin_max_attempts');

        $result = DB::transaction(function () use ($order, $data, $maxAttempts, $settlement) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, Order::AWAITING_HANDOVER_STATUSES, true)) {
                return ['error' => ["Cette commande n'est pas en attente de remise.", 422]];
            }

            // Verrouillée après trop d'essais : même le bon code est refusé jusqu'à la fin du blocage
            if ($locked->pin_locked_until && $locked->pin_locked_until->isFuture()) {
                return ['locked' => max(1, (int) ceil(now()->diffInSeconds($locked->pin_locked_until, false) / 60))];
            }

            if (! hash_equals((string) $locked->delivery_pin, $data['pin'])) {
                $attempts = $locked->pin_attempts + 1;

                if ($attempts >= $maxAttempts) {
                    $locked->update(['pin_attempts' => 0, 'pin_locked_until' => now()->addMinutes((int) config('flipit.pin_lockout_minutes'))]);

                    return ['wrong_pin' => 0];
                }

                $locked->update(['pin_attempts' => $attempts]);

                return ['wrong_pin' => $maxAttempts - $attempts];
            }

            return ['order' => $settlement->completeLocked($locked)];
        });

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error'][0]], $result['error'][1]);
        }

        if (isset($result['locked'])) {
            return response()->json([
                'message' => "Trop de tentatives. Réessayez dans {$result['locked']} minute(s).",
                'retry_after_minutes' => $result['locked'],
            ], 429);
        }

        if (isset($result['wrong_pin'])) {
            return response()->json(['message' => 'Code PIN incorrect.', 'remaining_attempts' => $result['wrong_pin']], 422);
        }

        return response()->json(['data' => $this->present($this->withRelations($result['order']), $user->id)]);
    }

    /**
     * Le vendeur renonce à la vente : l'acheteur est remboursé et l'article est de nouveau en vente.
     * Possible tant que la remise n'a pas eu lieu.
     */
    public function cancel(Request $request, Order $order, OrderSettlement $settlement): JsonResponse
    {
        $user = $request->user();

        if ($order->seller_id !== $user->id) {
            return response()->json(['message' => 'Seul le vendeur peut annuler la vente.'], 403);
        }

        try {
            $settlement->refund($order, 'cancelled_by_seller', "Vente annulée par le vendeur : l'acheteur est remboursé.");
        } catch (PaystackException $e) {
            Log::error('Remboursement (annulation vendeur) échoué', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            return response()->json(['message' => 'Le remboursement est momentanément impossible. Réessayez dans un instant.'], 502);
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->validator->errors()->first()], 422);
        }

        return response()->json(['data' => $this->present($this->withRelations($order->fresh()), $user->id)]);
    }

    /**
     * L'acheteur ou le vendeur signale un problème : la commande passe en litige et la remise (donc la
     * libération des fonds) est suspendue jusqu'à la décision de notre équipe.
     */
    public function dispute(Request $request, Order $order): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']], [
            'reason.required' => 'Expliquez le problème.',
            'reason.min' => 'Expliquez le problème en quelques mots (10 caractères minimum).',
            'reason.max' => 'Le message est trop long (500 caractères maximum).',
        ]);

        $user = $request->user();

        if (! in_array($user->id, [$order->buyer_id, $order->seller_id], true)) {
            return response()->json(['message' => 'Cette commande ne vous concerne pas.'], 403);
        }

        $result = DB::transaction(function () use ($order, $data, $user) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, Order::AWAITING_HANDOVER_STATUSES, true)) {
                return ['error' => ["Cette commande ne peut plus être contestée.", 422]];
            }

            $locked->update(['status' => 'disputed', 'dispute_reason' => $data['reason'], 'disputed_at' => now()]);

            $conversation = Conversation::firstOrCreate(
                ['item_id' => $locked->item_id, 'buyer_id' => $locked->buyer_id],
                ['seller_id' => $locked->seller_id, 'last_message_at' => now()],
            );
            $conversation->messages()->create([
                'sender_id' => $user->id,
                'type' => 'system',
                'content' => "Un litige a été ouvert. Notre équipe examine la commande ; la remise est suspendue d'ici là.",
            ]);
            $conversation->update(['last_message_at' => now()]);

            return ['order' => $locked];
        });

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error'][0]], $result['error'][1]);
        }

        return response()->json(['data' => $this->present($this->withRelations($result['order']), $user->id)]);
    }

    /**
     * Aperçu du prix avant paiement : exactement les montants que le checkout facturerait
     * (prix négocié compris), sans créer de commande.
     */
    public function quote(Request $request): JsonResponse
    {
        $data = $request->validate(['item_id' => ['required', 'uuid', 'exists:items,id']], [
            'item_id.required' => "L'article est obligatoire.",
            'item_id.exists' => "Cet article n'existe pas.",
        ]);

        $buyer = $request->user();
        $item = Item::findOrFail($data['item_id']);

        if ($item->seller_id === $buyer->id) {
            return response()->json(['message' => 'Vous ne pouvez pas acheter votre propre article.'], 422);
        }
        if ($item->status !== 'available') {
            return response()->json(['message' => "Cet article n'est plus disponible."], 409);
        }

        $amounts = $this->amountsFor($item, $buyer->id);

        return response()->json(['data' => $amounts + [
            'item_id' => $item->id,
            'currency' => config('flipit.currency'),
            'list_price' => (int) round((float) $item->price),
            'negotiated' => $amounts['item_price'] < (int) round((float) $item->price),
        ]]);
    }

    /**
     * Montants d'une commande. XOF : montants entiers (Paystack ignore la partie décimale).
     *
     * @return array{item_price: int, buyer_protection_fee: int, delivery_fee: int, total: int}
     */
    private function amountsFor(Item $item, string $buyerId): array
    {
        $price = (int) round($this->negotiatedPrice($item, $buyerId));
        $protection = (int) round($price * config('flipit.buyer_protection_percent') / 100 + config('flipit.buyer_protection_flat'));
        $delivery = (int) config('flipit.delivery_fee');

        return [
            'item_price' => $price,
            'buyer_protection_fee' => $protection,
            'delivery_fee' => $delivery,
            'total' => $price + $protection + $delivery,
        ];
    }

    /**
     * Prix négocié : dernière offre acceptée de l'acheteur sur cet article, sans jamais dépasser le prix
     * affiché. Une offre n'est valable que quelques heures APRÈS son acceptation (`updated_at` du message,
     * mis à jour quand le vendeur répond) : une vieille acceptation ne doit pas écraser des conditions plus récentes.
     */
    private function negotiatedPrice(Item $item, string $buyerId): float
    {
        $conversationId = Conversation::where('item_id', $item->id)->where('buyer_id', $buyerId)->value('id');

        $accepted = $conversationId
            ? Message::where('conversation_id', $conversationId)
                ->where('type', 'offer')->where('offer_status', 'accepted')
                ->where('updated_at', '>=', now()->subHours((int) config('flipit.offer_validity_hours')))
                ->latest('updated_at')->value('offer_amount')
            : null;

        return $accepted !== null ? min((float) $accepted, (float) $item->price) : (float) $item->price;
    }

    private function present(Order $order, string $viewerId): array
    {
        $isBuyer = $order->buyer_id === $viewerId;

        $other = $isBuyer ? $order->seller : $order->buyer;

        return [
            'id' => $order->id,
            'role' => $isBuyer ? 'buyer' : 'seller',
            // L'autre partie : le vendeur pour l'acheteur, l'acheteur pour le vendeur (jamais ses coordonnées)
            'counterpart' => $other ? ['id' => $other->id, 'full_name' => $other->full_name, 'avatar_url' => $other->avatar_url] : null,
            'status' => $order->status,
            'item' => [
                'id' => $order->item->id,
                'title' => $order->item->title,
                'thumb_url' => $order->item->images[0]['thumb_url'] ?? null,
            ],
            'item_price' => $order->item_price,
            'buyer_protection_fee' => $order->buyer_protection_fee,
            'delivery_fee' => $order->delivery_fee,
            'total_paid' => $order->total_paid,
            'currency' => config('flipit.currency'),
            // Le PIN n'est visible que par l'acheteur, qui le remet au vendeur à la livraison
            'delivery_pin' => $isBuyer && in_array($order->status, ['pending_payment', 'paid_in_escrow', 'shipped', 'delivered', 'disputed'], true)
                ? $order->delivery_pin : null,
            'paystack_reference' => $isBuyer ? $order->paystack_reference : null,
            'dispute_reason' => $order->dispute_reason,
            'resolution_note' => $order->resolution_note,
            'created_at' => $order->created_at,
            'completed_at' => $order->completed_at,
        ];
    }

    private function withRelations(Order $order): Order
    {
        return $order->load(['item:id,title,images', 'buyer:id,full_name,avatar_url', 'seller:id,full_name,avatar_url']);
    }
}

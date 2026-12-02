<?php

namespace App\Http\Controllers;

use App\Exceptions\PaystackException;
use App\Models\Conversation;
use App\Models\Item;
use App\Models\Message;
use App\Models\Order;
use App\Services\PaystackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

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
            $order->delete(); // jamais transmise à Paystack : sans conséquence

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
            // une commande jamais payée n'intéresse pas le vendeur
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
     */
    public function confirmDelivery(Request $request, Order $order): JsonResponse
    {
        $data = $request->validate(['pin' => ['required', 'digits:4']], [
            'pin.required' => 'Le code PIN est obligatoire.',
            'pin.digits' => 'Le code PIN contient 4 chiffres.',
        ]);

        $user = $request->user();

        if ($order->seller_id !== $user->id) {
            return response()->json(['message' => 'Seul le vendeur peut confirmer la remise.'], 403);
        }

        $key = 'order-pin:'.$order->id;
        $maxAttempts = (int) config('flipit.pin_max_attempts');

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            return response()->json(['message' => 'Trop de tentatives. Réessayez plus tard.'], 429);
        }

        $result = DB::transaction(function () use ($order, $data, $key, $user) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, ['paid_in_escrow', 'shipped', 'delivered'], true)) {
                return ['error' => ["Cette commande n'est pas en attente de remise.", 422]];
            }

            if (! hash_equals((string) $locked->delivery_pin, $data['pin'])) {
                RateLimiter::hit($key, (int) config('flipit.pin_lockout_minutes') * 60);

                return ['wrong_pin' => true];
            }

            $locked->update(['status' => 'completed', 'completed_at' => now()]);
            Item::whereKey($locked->item_id)->lockForUpdate()->update(['status' => 'sold']);
            // Le vendeur reçoit le prix de l'article ; les frais de protection restent à la plateforme
            $user->newQuery()->whereKey($user->id)->increment('wallet_balance', $locked->item_price);

            return ['order' => $locked];
        });

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error'][0]], $result['error'][1]);
        }

        if (isset($result['wrong_pin'])) {
            $remaining = max(0, $maxAttempts - RateLimiter::attempts($key));

            return response()->json(['message' => 'Code PIN incorrect.', 'remaining_attempts' => $remaining], 422);
        }

        RateLimiter::clear($key);

        return response()->json(['data' => $this->present($result['order']->load(['item:id,title,images', 'buyer:id,full_name,avatar_url', 'seller:id,full_name,avatar_url']), $user->id)]);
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

    /** Prix négocié : dernière offre acceptée de l'acheteur sur cet article, sans jamais dépasser le prix affiché. */
    private function negotiatedPrice(Item $item, string $buyerId): float
    {
        $conversationId = Conversation::where('item_id', $item->id)->where('buyer_id', $buyerId)->value('id');

        $accepted = $conversationId
            ? Message::where('conversation_id', $conversationId)
                ->where('type', 'offer')->where('offer_status', 'accepted')
                ->latest('created_at')->value('offer_amount')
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
            'delivery_pin' => $isBuyer && in_array($order->status, ['pending_payment', 'paid_in_escrow', 'shipped', 'delivered'], true)
                ? $order->delivery_pin : null,
            'paystack_reference' => $isBuyer ? $order->paystack_reference : null,
            'created_at' => $order->created_at,
            'completed_at' => $order->completed_at,
        ];
    }
}

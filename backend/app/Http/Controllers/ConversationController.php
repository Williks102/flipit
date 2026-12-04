<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMessageRequest;
use App\Models\Conversation;
use App\Models\Item;
use App\Models\Message;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ConversationController extends Controller
{
    /** Initialise ou récupère la conversation de l'acheteur autour d'un article. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['item_id' => ['required', 'uuid', 'exists:items,id']], [
            'item_id.required' => "L'article est obligatoire.",
            'item_id.exists' => "Cet article n'existe pas.",
        ]);

        $user = $request->user();
        $item = Item::findOrFail($data['item_id']);

        if ($item->seller_id === $user->id) {
            return response()->json(['message' => 'Vous ne pouvez pas discuter de votre propre article.'], 422);
        }

        $conversation = Conversation::where('item_id', $item->id)->where('buyer_id', $user->id)->first();
        $created = false;

        if (! $conversation) {
            if ($item->status !== 'available') {
                return response()->json(['message' => "Cet article n'est plus disponible."], 422);
            }

            try {
                $conversation = Conversation::create([
                    'item_id' => $item->id,
                    'buyer_id' => $user->id,
                    'seller_id' => $item->seller_id,
                    'last_message_at' => now(),
                ]);
                $created = true;
            } catch (UniqueConstraintViolationException) {
                // deux requêtes simultanées : l'autre a gagné, on récupère sa conversation
                $conversation = Conversation::where('item_id', $item->id)->where('buyer_id', $user->id)->firstOrFail();
            }
        }

        return response()->json(['data' => $this->summary($conversation, $user->id)], $created ? 201 : 200);
    }

    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $conversations = Conversation::query()
            ->withUnreadFor($userId)
            ->where(fn ($q) => $q->where('buyer_id', $userId)->orWhere('seller_id', $userId))
            ->orderByDesc('last_message_at')
            ->limit(100)
            ->get();

        return response()->json([
            'data' => $conversations->map(fn (Conversation $c) => $this->summary($c, $userId))->all(),
        ]);
    }

    /** Une conversation (résumé : article, autre participant, rôle, dernier message). */
    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        if ($denied = $this->denyNonParticipant($request, $conversation)) {
            return $denied;
        }

        return response()->json(['data' => $this->summary($conversation, $request->user()->id)]);
    }

    /**
     * Messages d'une conversation. Sans `since` : les `limit` derniers messages (50 par défaut, 100 max).
     * Avec `since` (date ISO du dernier message connu) : uniquement les plus récents, pour le polling.
     */
    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        if ($denied = $this->denyNonParticipant($request, $conversation)) {
            return $denied;
        }

        $params = $request->validate([
            'since' => ['sometimes', 'date'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $limit = $params['limit'] ?? 50;

        if (isset($params['since'])) {
            // Polling : les messages arrivés après le dernier connu
            $messages = $conversation->messages()
                ->where('created_at', '>', $params['since'])
                ->orderBy('created_at')->orderBy('id')
                ->limit($limit)
                ->get();
        } else {
            // Premier chargement : les derniers messages, restitués dans l'ordre chronologique
            $messages = $conversation->messages()
                ->orderByDesc('created_at')->orderByDesc('id')
                ->limit($limit)
                ->get()
                ->reverse()
                ->values();
        }

        return response()->json(['data' => $messages->map->toApiArray()->all()]);
    }

    /** Marque la conversation comme lue pour l'utilisateur (appelé à l'ouverture et à l'arrivée de nouveaux messages). */
    public function markRead(Request $request, Conversation $conversation): JsonResponse
    {
        if ($denied = $this->denyNonParticipant($request, $conversation)) {
            return $denied;
        }

        $conversation->markReadFor($request->user()->id);

        return response()->json(['data' => ['unread_count' => 0]]);
    }

    /** Total pour la pastille de l'onglet Messages : messages non lus, et nombre de conversations concernées. */
    public function unread(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $counts = Conversation::query()
            ->withUnreadFor($userId)
            ->where(fn ($q) => $q->where('buyer_id', $userId)->orWhere('seller_id', $userId))
            ->get()
            ->pluck('unread_count');

        return response()->json(['data' => [
            'messages' => (int) $counts->sum(),
            'conversations' => $counts->filter(fn ($n) => $n > 0)->count(),
        ]]);
    }

    public function sendMessage(StoreMessageRequest $request, Conversation $conversation): JsonResponse
    {
        if ($denied = $this->denyNonParticipant($request, $conversation)) {
            return $denied;
        }

        $user = $request->user();
        $data = $request->validated();
        $type = $data['type'] ?? 'text';

        $result = DB::transaction(function () use ($conversation, $user, $data, $type) {
            // Verrou sur la conversation : sérialise l'envoi d'offres concurrentes
            $locked = Conversation::whereKey($conversation->id)->lockForUpdate()->firstOrFail();

            if ($type === 'offer') {
                $item = Item::findOrFail($locked->item_id);

                if ($item->status !== 'available') {
                    return ['error' => ["Cet article n'est plus disponible.", 422]];
                }

                $amount = (float) $data['offer_amount'];
                if ($amount >= (float) $item->price) {
                    return ['error' => ["L'offre doit être inférieure au prix de l'article.", 422]];
                }

                $offers = $locked->messages()->where('type', 'offer')->latest('created_at')->latest('id')->get();
                $last = $offers->first();
                $isBuyer = $user->id === $locked->buyer_id;

                // Le plafond vaut pour la négociation en cours : un accord (même expiré) en ouvre une nouvelle
                $round = $offers->takeUntil(fn ($offer) => $offer->offer_status === 'accepted');
                if ($round->count() >= (int) config('flipit.offer_max_per_conversation')) {
                    return ['error' => ["Le nombre maximum d'offres échangées est atteint pour cet article.", 422]];
                }
                if ($last?->offer_status === 'pending' && $last->sender_id === $user->id) {
                    return ['error' => ['Une offre est déjà en attente de réponse.', 422]];
                }

                if ($isBuyer) {
                    // Face à une offre du vendeur en attente, l'acheteur peut en faire une nouvelle, plus basse
                    if ($last?->offer_status === 'pending' && $amount >= (float) $last->offer_amount) {
                        return ['error' => ["Votre offre doit être inférieure à celle du vendeur ({$this->formatAmount($last->offer_amount)}).", 422]];
                    }
                } else {
                    // Le vendeur répond à une offre de l'acheteur (en attente ou refusée) par sa propre offre, plus haute
                    if (! $last || $last->sender_id !== $locked->buyer_id || $last->offer_status === 'accepted') {
                        return ['error' => [$last?->offer_status === 'accepted'
                            ? 'Cette offre a déjà été acceptée.'
                            : "Vous pourrez faire une offre quand l'acheteur en aura fait une.", 422]];
                    }
                    if ($amount <= (float) $last->offer_amount) {
                        return ['error' => ["Votre offre doit dépasser celle de l'acheteur ({$this->formatAmount($last->offer_amount)}).", 422]];
                    }
                }

                // La nouvelle offre remplace l'offre en attente de l'autre partie
                if ($last?->offer_status === 'pending') {
                    Message::whereKey($last->id)->where('offer_status', 'pending')->update(['offer_status' => 'replaced', 'updated_at' => now()]);
                }
            }

            $message = $locked->messages()->create([
                'sender_id' => $user->id,
                'type' => $type,
                'content' => $data['content'] ?? null,
                'offer_amount' => $type === 'offer' ? $data['offer_amount'] : null,
                'offer_status' => $type === 'offer' ? 'pending' : null,
            ]);
            $locked->update(['last_message_at' => now()]);
            // Écrire dans une conversation, c'est l'avoir lue
            $locked->markReadFor($user->id);

            return ['message' => $message];
        });

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error'][0]], $result['error'][1]);
        }

        return response()->json(['data' => $result['message']->toApiArray()], 201);
    }

    private function formatAmount(mixed $amount): string
    {
        return number_format((float) $amount, 0, ',', ' ').' FCFA';
    }

    private function denyNonParticipant(Request $request, Conversation $conversation): ?JsonResponse
    {
        return $conversation->hasParticipant($request->user()->id)
            ? null
            : response()->json(['message' => "Vous ne faites pas partie de cette conversation."], 403);
    }

    private function summary(Conversation $conversation, string $userId): array
    {
        $conversation->loadMissing(['item:id,title,price,currency,status,images', 'buyer:id,full_name,avatar_url', 'seller:id,full_name,avatar_url']);
        $other = $conversation->buyer_id === $userId ? $conversation->seller : $conversation->buyer;
        $last = $conversation->messages()->latest('created_at')->latest('id')->first();

        return [
            'id' => $conversation->id,
            'item' => [
                'id' => $conversation->item->id,
                'title' => $conversation->item->title,
                'price' => $conversation->item->price,
                'currency' => $conversation->item->currency,
                'status' => $conversation->item->status,
                'thumb_url' => $conversation->item->images[0]['thumb_url'] ?? null,
            ],
            'role' => $conversation->buyer_id === $userId ? 'buyer' : 'seller',
            'other_user' => ['id' => $other->id, 'full_name' => $other->full_name, 'avatar_url' => $other->avatar_url],
            'last_message' => $last?->toApiArray(),
            'last_message_at' => $conversation->last_message_at,
            // Messages de l'autre participant non lus (déjà calculé par la liste, sinon compté ici)
            'unread_count' => (int) ($conversation->getAttribute('unread_count') ?? $conversation->unreadFor($userId)),
        ];
    }
}

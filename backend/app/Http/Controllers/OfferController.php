<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Item;
use App\Models\Message;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OfferController extends Controller
{
    /** L'autre partie accepte ou refuse une offre en attente. */
    public function respond(Request $request, Message $message): JsonResponse
    {
        $data = $request->validate(
            ['status' => ['required', Rule::in(['accepted', 'rejected'])]],
            ['status.required' => 'La réponse est obligatoire.', 'status.in' => 'La réponse doit être accepted ou rejected.'],
        );

        $user = $request->user();
        $conversation = Conversation::findOrFail($message->conversation_id);

        // C'est à l'autre partie de répondre : le vendeur à l'offre de l'acheteur, l'acheteur à l'offre du vendeur
        $responderId = $message->sender_id === $conversation->buyer_id ? $conversation->seller_id : $conversation->buyer_id;
        if ($responderId !== $user->id) {
            return response()->json(['message' => $user->id === $message->sender_id
                ? 'Vous ne pouvez pas répondre à votre propre offre.'
                : 'Cette offre ne vous concerne pas.'], 403);
        }

        $result = DB::transaction(function () use ($message, $conversation, $data, $user) {
            // Même verrou que l'envoi d'une offre (conversation, puis message) : une réponse et une nouvelle offre
            // simultanées ne peuvent pas se croiser
            Conversation::whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            $locked = Message::whereKey($message->id)->lockForUpdate()->firstOrFail();

            if ($locked->type !== 'offer' || $locked->offer_status !== 'pending') {
                return ['error' => ["Cette offre n'est plus en attente.", 422]];
            }
            if (Item::findOrFail($conversation->item_id)->status !== 'available') {
                return ['error' => ["Cet article n'est plus disponible.", 422]];
            }

            $locked->update(['offer_status' => $data['status']]);

            $conversation->messages()->create([
                'sender_id' => $user->id,
                'type' => 'system',
                'content' => $data['status'] === 'accepted' ? 'Offre acceptée.' : 'Offre refusée.',
            ]);
            $conversation->update(['last_message_at' => now()]);
            // Répondre à une offre, c'est avoir lu la conversation
            $conversation->markReadFor($user->id);

            return ['message' => $locked->fresh()];
        });

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error'][0]], $result['error'][1]);
        }

        return response()->json(['data' => $result['message']->toApiArray()]);
    }
}

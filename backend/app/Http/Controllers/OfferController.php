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
    /** Le vendeur accepte ou refuse une offre en attente. */
    public function respond(Request $request, Message $message): JsonResponse
    {
        $data = $request->validate(
            ['status' => ['required', Rule::in(['accepted', 'rejected'])]],
            ['status.required' => 'La réponse est obligatoire.', 'status.in' => 'La réponse doit être accepted ou rejected.'],
        );

        $user = $request->user();
        $conversation = Conversation::findOrFail($message->conversation_id);

        if ($conversation->seller_id !== $user->id) {
            return response()->json(['message' => 'Seul le vendeur peut répondre à une offre.'], 403);
        }

        $result = DB::transaction(function () use ($message, $conversation, $data, $user) {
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

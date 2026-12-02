<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Item;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ItemAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $params = $request->validate([
            'status' => ['sometimes', Rule::in(['available', 'reserved', 'sold'])],
            'q' => ['sometimes', 'string', 'max:100'],
        ]);

        $items = Item::query()
            ->with('seller:id,full_name,email')
            ->when($params['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($params['q'] ?? null, function ($q, $term) {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';
                $q->where(fn ($w) => $w->where('title', 'ilike', $like)->orWhere('brand', 'ilike', $like));
            })
            ->latest('created_at')
            ->paginate(20);

        return response()->json([
            'data' => $items->getCollection()->map(fn (Item $i) => [
                'id' => $i->id,
                'title' => $i->title,
                'price' => $i->price,
                'currency' => $i->currency,
                'status' => $i->status,
                'city' => $i->city,
                'thumb_url' => $i->images[0]['thumb_url'] ?? null,
                'seller' => $i->seller?->only(['id', 'full_name', 'email']),
                'created_at' => $i->created_at,
            ])->all(),
            'meta' => ['current_page' => $items->currentPage(), 'last_page' => $items->lastPage(), 'total' => $items->total()],
        ]);
    }

    /** Retire un article (contenu inapproprié, arnaque…). Impossible s'il a une commande payée ou remboursée. */
    public function destroy(Request $request, Item $item): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']], [
            'reason.required' => 'Indiquez la raison du retrait.',
        ]);

        $error = DB::transaction(function () use ($item) {
            $locked = Item::query()->whereKey($item->id)->lockForUpdate()->first();
            if (! $locked) {
                return 'Cet article n\'existe plus.';
            }
            if ($locked->orders()->whereNotIn('status', ['pending_payment', 'cancelled'])->exists()) {
                return 'Cet article est lié à une commande payée : réglez d\'abord la commande (remboursement ou validation).';
            }

            $locked->orders()->whereIn('status', ['pending_payment', 'cancelled'])->delete();
            $locked->delete();

            return null;
        });

        if ($error) {
            return response()->json(['message' => $error], 422);
        }

        AdminAuditLog::record($request->user(), 'item.remove', 'item', $item->id, ['title' => $item->title, 'seller_id' => $item->seller_id, 'reason' => $data['reason']]);

        return response()->json(['message' => 'Article retiré.']);
    }
}

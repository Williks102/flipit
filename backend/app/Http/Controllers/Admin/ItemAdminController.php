<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreItemRequest;
use App\Http\Resources\ItemResource;
use App\Models\AdminAuditLog;
use App\Models\Item;
use App\Services\CloudinaryService;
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

    public function show(Item $item): JsonResponse
    {
        $item->load('seller:id,full_name,rating,reviews_count,verification_status,city,commune,avatar_url');

        return response()->json(['data' => (new ItemResource($item))->resolve()]);
    }

    /** Publie un article au nom de l'administrateur (catalogue officiel, article de démonstration…). */
    public function store(StoreItemRequest $request, CloudinaryService $cloudinary): JsonResponse
    {
        $admin = $request->user();
        $data = $request->validated();

        $item = Item::create([
            'seller_id' => $admin->id,
            'category_id' => $data['category_id'],
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'price' => $data['price'],
            'currency' => 'XOF',
            'condition' => $data['condition'],
            'size' => $data['size'] ?? null,
            'brand' => $data['brand'] ?? null,
            'city' => $data['city'] ?? $admin->city,
            'commune' => array_key_exists('commune', $data) ? $data['commune'] : $admin->commune,
            'status' => 'available',
            'tags' => $data['tags'] ?? [],
            'images' => collect($data['images'])->map(fn ($image) => $cloudinary->imageFor($image['public_id']))->all(),
        ]);

        AdminAuditLog::record($admin, 'item.create', 'item', $item->id, ['title' => $item->title]);
        $item->load('seller:id,full_name,rating,reviews_count,verification_status,city,commune,avatar_url');

        return response()->json(['data' => (new ItemResource($item))->resolve()], 201);
    }

    /**
     * Modifie n'importe quel article, quel que soit son statut. Les photos déjà présentes sont conservées telles
     * quelles ; une nouvelle photo doit provenir du dossier Cloudinary de l'administrateur.
     */
    public function update(Request $request, Item $item, CloudinaryService $cloudinary): JsonResponse
    {
        $existing = collect($item->images)->pluck('public_id')->all();
        $adminPattern = $cloudinary->publicIdPattern($request->user()->id);

        if (is_array($request->tags)) {
            $request->merge(['tags' => collect($request->tags)->filter(fn ($t) => is_string($t) && trim($t) !== '')
                ->map(fn ($t) => mb_strtolower(trim($t)))->unique()->values()->all()]);
        }

        $data = $request->validate([
            'category_id' => ['sometimes', 'integer', Rule::exists('categories', 'id')],
            'title' => ['sometimes', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'price' => ['sometimes', 'numeric', 'min:1', 'max:99999999'],
            'condition' => ['sometimes', Rule::in(['new_with_tags', 'like_new', 'good', 'fair'])],
            'size' => ['sometimes', 'nullable', 'string', 'max:30'],
            'brand' => ['sometimes', 'nullable', 'string', 'max:80'],
            'city' => ['sometimes', 'string', 'max:80'],
            'commune' => ['sometimes', 'nullable', 'string', 'max:80'],
            'tags' => ['sometimes', 'array', 'max:10'],
            'tags.*' => ['string', 'max:30'],
            'images' => ['sometimes', 'array', 'min:1', 'max:8'],
            'images.*.public_id' => ['required', 'string', 'distinct', function ($attribute, $value, $fail) use ($existing, $adminPattern) {
                if (! in_array($value, $existing, true) && ! preg_match($adminPattern, $value)) {
                    $fail('Photo invalide : envoyez-la d\'abord avec la signature fournie par l\'application.');
                }
            }],
        ], [
            'images.min' => 'Ajoutez au moins une photo.',
            'images.max' => 'Maximum 8 photos.',
            'images.*.public_id.distinct' => 'La même photo est envoyée deux fois.',
            'price.min' => 'Le prix doit être supérieur à 0.',
        ]);

        if (isset($data['images'])) {
            $data['images'] = collect($data['images'])->map(fn ($image) => $cloudinary->imageFor($image['public_id']))->all();
        }

        $item->update($data);
        AdminAuditLog::record($request->user(), 'item.update', 'item', $item->id, ['title' => $item->title, 'fields' => array_keys($data)]);
        $item->load('seller:id,full_name,rating,reviews_count,verification_status,city,commune,avatar_url');

        return response()->json(['data' => (new ItemResource($item))->resolve()]);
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

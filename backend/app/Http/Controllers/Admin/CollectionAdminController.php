<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\DiscoveryCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Collections de l'écran Explore (bannières thématiques). */
class CollectionAdminController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => DiscoveryCollection::orderBy('sort_order')->orderBy('id')->get()->map(fn ($c) => $this->present($c))->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules());
        $data['slug'] = $this->uniqueSlug($data['slug'] ?? $data['title']);
        $collection = DiscoveryCollection::create($data);

        AdminAuditLog::record($request->user(), 'collection.create', 'collection', (string) $collection->id, ['title' => $collection->title]);

        return response()->json(['data' => $this->present($collection)], 201);
    }

    public function update(Request $request, DiscoveryCollection $collection): JsonResponse
    {
        $data = $request->validate($this->rules($collection));
        if (isset($data['slug'])) {
            $data['slug'] = Str::slug($data['slug']);
        }
        $collection->update($data);

        AdminAuditLog::record($request->user(), 'collection.update', 'collection', (string) $collection->id, ['fields' => array_keys($data)]);

        return response()->json(['data' => $this->present($collection->fresh())]);
    }

    public function destroy(Request $request, DiscoveryCollection $collection): JsonResponse
    {
        AdminAuditLog::record($request->user(), 'collection.delete', 'collection', (string) $collection->id, ['title' => $collection->title]);
        $collection->delete();

        return response()->json(['message' => 'Collection supprimée.']);
    }

    private function rules(?DiscoveryCollection $existing = null): array
    {
        $required = $existing ? 'sometimes' : 'required';

        return [
            'title' => [$required, 'string', 'max:100'],
            'subtitle' => ['sometimes', 'nullable', 'string', 'max:150'],
            'slug' => ['sometimes', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('discovery_collections', 'slug')->ignore($existing?->id)],
            'banner_image_url' => [$required, 'url', 'max:500'],
            'theme_color' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'filter_rules' => [$required, 'array'],
            'filter_rules.category_ids' => ['sometimes', 'array'],
            'filter_rules.category_ids.*' => ['integer', 'exists:categories,id'],
            'filter_rules.max_price' => ['sometimes', 'numeric', 'min:1'],
            'filter_rules.tags' => ['sometimes', 'array', 'max:10'],
            'filter_rules.tags.*' => ['string', 'max:30'],
            'filter_rules.conditions' => ['sometimes', 'array'],
            'filter_rules.conditions.*' => [Rule::in(['new_with_tags', 'like_new', 'good', 'fair'])],
            'is_featured' => ['sometimes', 'boolean'],
            'expires_at' => ['sometimes', 'nullable', 'date'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
        ];
    }

    private function uniqueSlug(string $base): string
    {
        $slug = Str::slug($base) ?: 'collection';
        $candidate = $slug;
        for ($i = 2; DiscoveryCollection::where('slug', $candidate)->exists(); $i++) {
            $candidate = "{$slug}-{$i}";
        }

        return $candidate;
    }

    private function present(DiscoveryCollection $c): array
    {
        return $c->only(['id', 'title', 'subtitle', 'slug', 'banner_image_url', 'theme_color', 'filter_rules', 'is_featured', 'expires_at', 'sort_order'])
            + ['is_expired' => $c->expires_at !== null && $c->expires_at->isPast()];
    }
}

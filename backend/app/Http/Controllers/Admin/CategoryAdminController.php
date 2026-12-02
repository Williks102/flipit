<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Catégories de la grille Explore. On les désactive plutôt que de les supprimer (les articles y sont rattachés). */
class CategoryAdminController extends Controller
{
    public function index(): JsonResponse
    {
        $counts = \App\Models\Item::query()->selectRaw('category_id, count(*) as total')->groupBy('category_id')->pluck('total', 'category_id');

        return response()->json(['data' => Category::orderBy('sort_order')->orderBy('name')->get()->map(fn (Category $c) => [
            'id' => $c->id,
            'parent_id' => $c->parent_id,
            'name' => $c->name,
            'slug' => $c->slug,
            'cover_image_url' => $c->cover_image_url,
            'sort_order' => $c->sort_order,
            'is_active' => $c->is_active,
            'items_count' => (int) ($counts[$c->id] ?? 0),
        ])->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'parent_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'cover_image_url' => ['sometimes', 'nullable', 'url', 'max:500'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $slug = Str::slug($data['name']) ?: 'categorie';
        for ($i = 2; Category::where('slug', $slug)->exists(); $i++) {
            $slug = Str::slug($data['name'])."-{$i}";
        }

        $category = Category::create($data + ['slug' => $slug]);

        AdminAuditLog::record($request->user(), 'category.create', 'category', (string) $category->id, ['name' => $category->name]);

        return response()->json(['data' => $category->fresh()], 201);
    }

    public function update(Request $request, Category $category): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'parent_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id', Rule::notIn([$category->id])],
            'cover_image_url' => ['sometimes', 'nullable', 'url', 'max:500'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $category->update($data);

        AdminAuditLog::record($request->user(), 'category.update', 'category', (string) $category->id, ['fields' => array_keys($data)]);

        return response()->json(['data' => $category->fresh()]);
    }
}

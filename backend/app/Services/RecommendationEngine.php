<?php

namespace App\Services;

use App\Casts\PgTextArray;
use App\Models\Category;
use App\Models\DiscoveryCollection;
use App\Models\Item;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class RecommendationEngine
{
    /** En dessous de ce nombre de cartes, le deck est considéré comme épuisé. */
    public const EXHAUSTED_THRESHOLD = 5;

    /** Fenêtre de fraîcheur : un article perd son bonus de fraîcheur après 7 jours. */
    private const FRESHNESS_WINDOW_HOURS = 168;

    /**
     * @param  array{collection_slug?: string, category_slug?: string, city?: string, commune?: string, max_price?: numeric, size?: string, limit?: int, exclude?: array<int, string>}  $filters
     * @return array{items: Collection<int, Item>, is_exhausted: bool}
     */
    public function feed(User $user, array $filters): array
    {
        $limit = (int) ($filters['limit'] ?? 15);
        $exclude = $filters['exclude'] ?? [];

        $items = $this->baseQuery($user, $exclude)
            ->tap(fn (Builder $q) => $this->applyFilters($q, $filters))
            ->tap(fn (Builder $q) => $this->applyScore($q))
            ->limit($limit)
            ->get();

        $isExhausted = $items->count() < min(self::EXHAUSTED_THRESHOLD, $limit);

        if ($isExhausted) {
            $items = $items->concat($this->similarInSameCity($user, $filters, $exclude, $items, $limit));
        }

        return ['items' => $items->values(), 'is_exhausted' => $isExhausted];
    }

    /**
     * Articles disponibles, hors articles de l'utilisateur et hors articles déjà swipés
     * (règles d'or de CLAUDE.md).
     *
     * @param  array<int, string>  $exclude  identifiants déjà présents dans le deck local du client
     */
    private function baseQuery(User $user, array $exclude): Builder
    {
        return Item::query()
            ->available()
            ->where('items.seller_id', '!=', $user->id)
            ->whereNotExists(fn ($s) => $s->selectRaw('1')
                ->from('swipes')
                ->whereColumn('swipes.item_id', 'items.id')
                ->where('swipes.user_id', $user->id))
            ->when($exclude !== [], fn (Builder $q) => $q->whereNotIn('items.id', $exclude))
            ->with('seller:id,full_name,rating,reviews_count,verification_status,city,commune,avatar_url');
    }

    private function applyFilters(Builder $q, array $filters): void
    {
        if (! empty($filters['collection_slug'])) {
            $this->applyCollectionRules($q, $filters['collection_slug']);
        }

        if (! empty($filters['category_slug'])) {
            $category = Category::where('slug', $filters['category_slug'])->where('is_active', true)->first();
            $q->whereIn('items.category_id', $category ? $category->selfAndChildrenIds() : [0]);
        }

        foreach (['city', 'commune', 'size'] as $column) {
            if (! empty($filters[$column])) {
                $q->where("items.{$column}", $filters[$column]);
            }
        }

        if (isset($filters['max_price'])) {
            $q->where('items.price', '<=', $filters['max_price']);
        }
    }

    private function applyCollectionRules(Builder $q, string $slug): void
    {
        $collection = DiscoveryCollection::active()->where('slug', $slug)->first();

        if (! $collection) {
            $q->whereRaw('1 = 0');

            return;
        }

        $rules = $collection->filter_rules ?? [];

        if (! empty($rules['category_ids'])) {
            $q->whereIn('items.category_id', $rules['category_ids']);
        }
        if (isset($rules['max_price'])) {
            $q->where('items.price', '<=', $rules['max_price']);
        }
        if (! empty($rules['conditions'])) {
            $q->whereIn('items.condition', $rules['conditions']);
        }
        if (! empty($rules['tags'])) {
            // opérateur de chevauchement PostgreSQL : au moins un tag en commun
            $q->whereRaw('items.tags && ?::text[]', [PgTextArray::toLiteral($rules['tags'])]);
        }
    }

    /**
     * Score hybride : likes * 2 + fraîcheur (en heures restantes dans la fenêtre de 7 jours).
     * L'identifiant départage les égalités pour garder un ordre stable.
     */
    private function applyScore(Builder $q): void
    {
        $window = self::FRESHNESS_WINDOW_HOURS;

        $q->orderByRaw(
            "(items.likes_count * 2 + GREATEST(0, {$window} - EXTRACT(EPOCH FROM (NOW() - items.created_at)) / 3600)) DESC"
        )->orderByDesc('items.created_at')->orderBy('items.id');
    }

    /**
     * Deck presque vide : complète avec des articles de la même ville, sans les autres filtres.
     *
     * @return Collection<int, Item>
     */
    private function similarInSameCity(User $user, array $filters, array $exclude, Collection $already, int $limit): Collection
    {
        $remaining = $limit - $already->count();
        if ($remaining <= 0) {
            return collect();
        }

        $city = $filters['city'] ?? $user->city;

        return $this->baseQuery($user, array_merge($exclude, $already->pluck('id')->all()))
            ->where('items.city', $city)
            ->tap(fn (Builder $q) => $this->applyScore($q))
            ->limit($remaining)
            ->get()
            ->each(fn (Item $item) => $item->setAttribute('is_similar', true));
    }
}

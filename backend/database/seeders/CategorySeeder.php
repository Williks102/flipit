<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

/**
 * Catégories de base de la grille Explore (SPEC.md §1.1).
 * Idempotent : peut être relancé à chaque déploiement sans écraser les modifications ultérieures.
 */
class CategorySeeder extends Seeder
{
    public const CATEGORIES = [
        ['slug' => 'mode-homme', 'name' => 'Mode Homme'],
        ['slug' => 'mode-femme', 'name' => 'Mode Femme'],
        ['slug' => 'chaussures', 'name' => 'Chaussures'],
        ['slug' => 'tech-gadgets', 'name' => 'Tech & Gadgets'],
        ['slug' => 'maison-deco', 'name' => 'Maison & Déco'],
        ['slug' => 'beaute', 'name' => 'Beauté'],
    ];

    public function run(): void
    {
        foreach (self::CATEGORIES as $index => $category) {
            Category::firstOrCreate(
                ['slug' => $category['slug']],
                ['name' => $category['name'], 'sort_order' => $index + 1, 'is_active' => true],
            );
        }
    }
}

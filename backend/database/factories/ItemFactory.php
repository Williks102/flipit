<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Item> */
class ItemFactory extends Factory
{
    protected $model = Item::class;

    public function definition(): array
    {
        return [
            'seller_id' => User::factory(),
            'category_id' => Category::factory(),
            'title' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'price' => fake()->numberBetween(1000, 50000),
            'condition' => 'good',
            'city' => 'Abidjan',
            'status' => 'available',
            'tags' => [],
            'images' => [['thumb_url' => 'https://example.com/t.webp', 'full_url' => 'https://example.com/f.webp']],
        ];
    }
}

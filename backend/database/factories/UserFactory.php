<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'full_name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->unique()->numerify('+225##########'),
            'password_hash' => Hash::make('password'),
            'city' => 'Abidjan',
            'commune' => fake()->randomElement(['Cocody', 'Yopougon', 'Marcory']),
        ];
    }
}

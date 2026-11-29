<?php

namespace Database\Factories;

use App\Models\Movement;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class MovementFactory extends Factory
{
    protected $model = Movement::class;

    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'delta' => fake()->numberBetween(1, 100),
            'reason' => fake()->sentence(4),
            'user_id' => User::factory(),
            'created_at' => now(),
        ];
    }
}

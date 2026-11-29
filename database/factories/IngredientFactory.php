<?php

namespace Database\Factories;

use App\Models\Ingredient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * 食材工厂
 */
class IngredientFactory extends Factory
{
    protected $model = Ingredient::class;

    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'unit' => fake()->randomElement(['g', 'ml', 'pcs']),
            'notes' => fake()->sentence(),
            'storage_method' => fake()->randomElement(['frozen', 'refrigerated', 'room']),
            'vacuum_packed' => fake()->boolean(),
            'marinated' => fake()->boolean(),
            'weekly_purchase' => fake()->boolean(),
            'stock' => fake()->numberBetween(0, 1000),
            'target' => fake()->numberBetween(500, 2000),
            'is_storable' => fake()->boolean(),
            'category' => fake()->randomElement(['meat', 'veg', 'seasoning']),
        ];
    }
}
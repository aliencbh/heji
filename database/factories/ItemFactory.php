<?php

namespace Database\Factories;

use App\Models\Item;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * 库存物品工厂
 */
class ItemFactory extends Factory
{
    protected $model = Item::class;

    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'unit' => fake()->randomElement(['kg', 'g', 'L', 'ml', 'pcs']),
            'stock' => fake()->numberBetween(0, 1000),
        ];
    }
}
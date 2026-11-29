<?php

namespace Database\Factories;

use App\Models\Ingredient;
use App\Support\DbValues;
use Illuminate\Database\Eloquent\Factories\Factory;

class IngredientFactory extends Factory
{
    protected $model = Ingredient::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'unit' => '克',
            'notes' => fake()->optional()->sentence(),
            'weekly' => fake()->boolean(),
            'storable' => fake()->boolean(),
            'marinate' => fake()->boolean(),
            'vacuum' => fake()->boolean(),
            'storage' => fake()->randomElement(explode(',', DbValues::STORAGE_LIST)),
            'reserve' => fake()->randomFloat(3, 0, 5000),
            'remaining' => fake()->randomFloat(3, 0, 5000),
        ];
    }
}

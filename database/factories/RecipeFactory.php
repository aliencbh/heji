<?php

namespace Database\Factories;

use App\Models\Recipe;
use App\Support\DbValues;
use Illuminate\Database\Eloquent\Factories\Factory;

class RecipeFactory extends Factory
{
    protected $model = Recipe::class;

    public function definition(): array
    {
        $kind = fake()->randomElement(DbValues::SLOTS);
        $family = match ($kind) {
            DbValues::MEAT => fake()->randomElement(config('heji.meats')),
            DbValues::VEG => fake()->randomElement(config('heji.vegetables')),
            DbValues::SOUP => '汤',
            default => fake()->randomElement(config('heji.extras')),
        };

        return [
            'name' => fake()->unique()->words(3, true),
            'kind' => $kind,
            'family' => $family,
            'method' => fake()->paragraph(),
            'adjustment' => null,
            'tasty' => true,
            'cooked' => false,
        ];
    }
}

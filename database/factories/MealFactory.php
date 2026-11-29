<?php

namespace Database\Factories;

use App\Models\Meal;
use App\Models\MealDay;
use App\Models\Recipe;
use Illuminate\Database\Eloquent\Factories\Factory;

class MealFactory extends Factory
{
    protected $model = Meal::class;

    public function definition(): array
    {
        $day = MealDay::factory()->create()->day->toDateString();

        return [
            'day' => $day,
            'slot' => fake()->randomElement(\App\Support\DbValues::SLOTS),
            'recipe_id' => Recipe::factory(),
        ];
    }
}

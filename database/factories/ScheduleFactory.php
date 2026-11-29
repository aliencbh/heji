<?php

namespace Database\Factories;

use App\Models\Recipe;
use App\Models\Schedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * 排期工厂
 */
class ScheduleFactory extends Factory
{
    protected $model = Schedule::class;

    public function definition(): array
    {
        return [
            'date' => fake()->dateTimeBetween('today', '+30 days')->format('Y-m-d'),
            'recipe_id' => Recipe::factory(),
        ];
    }
}
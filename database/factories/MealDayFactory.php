<?php

namespace Database\Factories;

use App\Models\MealDay;
use Illuminate\Database\Eloquent\Factories\Factory;

class MealDayFactory extends Factory
{
    protected $model = MealDay::class;

    public function definition(): array
    {
        return [
            'day' => fake()->unique()->dateTimeBetween('tomorrow', '+90 days')->format('Y-m-d'),
            'skipped' => false,
            'rule_day' => null,
        ];
    }
}

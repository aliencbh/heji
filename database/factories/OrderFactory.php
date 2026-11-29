<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * 订单工厂
 */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'total' => fake()->numberBetween(1000, 50000),
            'status' => fake()->randomElement(['pending', 'processing', 'completed', 'cancelled']),
            'nonce' => fake()->unique()->uuid(),
        ];
    }
}
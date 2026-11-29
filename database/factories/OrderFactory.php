<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\User;
use App\Support\DbValues;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'nonce' => (string) Str::uuid(),
            'status' => DbValues::PENDING,
            'total' => fake()->randomFloat(2, 0, 999999),
            'created_at' => now(),
        ];
    }
}

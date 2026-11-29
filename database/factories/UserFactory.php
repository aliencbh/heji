<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'SecurePass123',
            'developer' => false,
            'remember_token' => Str::random(60),
        ];
    }

    public function developer(): static
    {
        return $this->state(fn () => ['developer' => true]);
    }
}

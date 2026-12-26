<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

it('marks authenticated settings responses as private and uncacheable', function (string $routeName, bool $requiresPasswordConfirmation) {
    $user = User::factory()->create();

    $request = $this->actingAs($user);

    if ($requiresPasswordConfirmation) {
        $request = $request->withSession(['auth.password_confirmed_at' => time()]);
    }

    $request
        ->get(route($routeName))
        ->assertOk()
        ->assertHeaderContains('Cache-Control', 'private')
        ->assertHeaderContains('Cache-Control', 'no-store');
})->with([
    'profile' => ['profile.edit', false],
    'appearance' => ['appearance.edit', false],
    'security' => ['security.edit', true],
]);

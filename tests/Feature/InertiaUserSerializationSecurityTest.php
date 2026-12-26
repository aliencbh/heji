<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('shared Inertia user data omits sensitive fields', function () {
    $user = User::factory()->create([
        'password' => 'step-11-test-password',
        'remember_token' => 'step-11-test-remember-token',
        'two_factor_secret' => encrypt('step-11-test-two-factor-secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['step-11-test-recovery-code'], JSON_THROW_ON_ERROR)),
        'is_site_admin' => true,
    ]);

    $this->withoutVite();

    $this->actingAs($user)
        ->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.id', $user->id)
            ->where('auth.user.email', $user->email)
            ->missing('auth.user.password')
            ->missing('auth.user.remember_token')
            ->missing('auth.user.two_factor_secret')
            ->missing('auth.user.two_factor_recovery_codes')
            ->missing('auth.user.is_site_admin')
        );
});

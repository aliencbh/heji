<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('shared Inertia user data omits sensitive fields', function (bool $verified) {
    $user = User::factory()->create([
        'email_verified_at' => $verified ? now()->startOfSecond() : null,
        'password' => 'step-11-test-password',
        'remember_token' => 'step-11-test-remember-token',
        'two_factor_secret' => encrypt('step-11-test-two-factor-secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['step-11-test-recovery-code'], JSON_THROW_ON_ERROR)),
        'is_site_admin' => true,
    ]);
    $user->load('ownedTeams');
    $user->setAttribute('internal_note', 'step-13-test-internal-note');

    $this->withoutVite();

    $this->actingAs($user)
        ->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('auth.user', 8)
            ->where('auth.user.id', $user->id)
            ->where('auth.user.name', $user->name)
            ->where('auth.user.username', $user->username)
            ->where('auth.user.email', $user->email)
            ->where('auth.user.phone', $user->phone)
            ->where('auth.user.email_verified_at', $user->email_verified_at?->toJSON())
            ->where('auth.user.created_at', $user->created_at?->toJSON())
            ->where('auth.user.updated_at', $user->updated_at?->toJSON())
            ->missing('auth.user.password')
            ->missing('auth.user.remember_token')
            ->missing('auth.user.two_factor_secret')
            ->missing('auth.user.two_factor_recovery_codes')
            ->missing('auth.user.is_site_admin')
            ->missing('auth.user.internal_note')
            ->missing('auth.user.owned_teams')
        );
})->with([
    'verified email' => [true],
    'unverified email' => [false],
]);

test('shared Inertia user data is null for guests', function () {
    $this->withoutVite();

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('auth.user', null));
});

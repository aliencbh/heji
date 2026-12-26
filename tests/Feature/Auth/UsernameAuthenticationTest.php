<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

test('users authenticate with their account identifier', function () {
    $user = User::factory()->create(['username' => 'account_user']);

    $this->post(route('login.store'), [
        'username' => 'account_user',
        'password' => 'password',
    ])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});

test('email addresses cannot be used as login identifiers', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertGuest();
});

test('registration preserves the account identifier casing', function () {
    $this->post(route('register.store'), [
        'username' => 'Account_User',
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect(route('dashboard'));

    expect(User::query()->where('username', 'Account_User')->exists())->toBeTrue();
});

test('the account identifier is immutable in profile updates', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'username' => 'changed_account',
            'name' => 'Updated Name',
            'email' => $user->email,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->username)->not->toBe('changed_account');
});

test('password reset links are requested with the email address', function () {
    Notification::fake();
    $user = User::factory()->create();

    $this->post(route('password.email'), [
        'email' => $user->email,
    ])->assertSessionHasNoErrors();

    Notification::assertSentTo($user, ResetPassword::class);
});

<?php

use App\Models\User;

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register', function () {
    $response = $this->post(route('register.store'), [
        'username' => 'testuser',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertAuthenticated();

    $user = User::where('email', 'test@example.com')->first();
    expect($user?->username)->toBe('testuser')
        ->and($user?->id)->toBeGreaterThan(User::DEVELOPER_ID);
    $this->assertDatabaseMissing('users', ['id' => User::DEVELOPER_ID]);
    $response->assertRedirect(route('dashboard'));
});

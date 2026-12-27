<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('registration rejects passwords longer than bcrypt can use', function () {
    $password = str_repeat('é', 37);

    $this->post(route('register.store'), [
        'username' => 'longpassword',
        'email' => 'longpassword@example.test',
        'password' => $password,
        'password_confirmation' => $password,
    ])->assertSessionHasErrors('password');

    expect(User::query()->where('email', 'longpassword@example.test')->exists())->toBeFalse();
});

test('password changes reject passwords longer than bcrypt can use', function () {
    $user = User::factory()->create();
    $password = str_repeat('é', 37);

    $this->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => $password,
            'password_confirmation' => $password,
        ])
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('security.edit'));

    expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
});

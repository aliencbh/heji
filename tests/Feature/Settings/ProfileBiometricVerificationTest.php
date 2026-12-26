<?php

use App\Models\User;

test('email changes require both biometric verifications', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => 'new-email@example.com',
            'phone' => $user->phone,
        ])
        ->assertSessionHasErrors('biometric')
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email)->not->toBe('new-email@example.com');
});

test('phone changes require both biometric verifications', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '12025550101',
        ])
        ->assertSessionHasErrors('biometric')
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->phone)->toBeNull();
});

test('recent distinct biometric verifications authorize contact changes once', function () {
    $user = User::factory()->create();
    $timestamp = now()->timestamp;

    $this->actingAs($user)
        ->withSession([
            'profile.biometric' => [
                'user_id' => (string) $user->id,
                'fingerprint_verified_at' => $timestamp,
                'face_verified_at' => $timestamp,
                'fingerprint_passkey_id' => '11',
                'face_passkey_id' => '22',
            ],
        ])
        ->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => 'new-email@example.com',
            'phone' => '12025550101',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email)->toBe('new-email@example.com')
        ->and($user->phone)->toBe('12025550101')
        ->and(session('profile.biometric'))->toBeNull();
});

test('phone numbers accept only ten or eleven digits', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '1202-555-0101',
        ])
        ->assertSessionHasErrors('phone')
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->phone)->toBeNull();

    $verification = [
        'user_id' => (string) $user->id,
        'fingerprint_verified_at' => now()->timestamp,
        'face_verified_at' => now()->timestamp,
        'fingerprint_passkey_id' => '11',
        'face_passkey_id' => '22',
    ];

    $this->actingAs($user)
        ->withSession(['profile.biometric' => $verification])
        ->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '12025550101',
        ])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->phone)->toBe('12025550101');
});

test('stale or repeated biometric verification cannot authorize a contact change', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession([
            'profile.biometric' => [
                'user_id' => (string) $user->id,
                'fingerprint_verified_at' => now()->subMinutes(6)->timestamp,
                'face_verified_at' => now()->subMinutes(6)->timestamp,
                'fingerprint_passkey_id' => '11',
                'face_passkey_id' => '11',
            ],
        ])
        ->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => 'new-email@example.com',
            'phone' => $user->phone,
        ])
        ->assertSessionHasErrors('biometric')
        ->assertRedirect(route('profile.edit'));
});

test('name changes do not require biometric verification', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Updated Name',
            'email' => $user->email,
            'phone' => $user->phone,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->name)->toBe('Updated Name');
});

test('biometric verification options require authentication', function () {
    $this->get('/settings/profile/biometric/fingerprint/options')
        ->assertRedirect(route('login'));
});

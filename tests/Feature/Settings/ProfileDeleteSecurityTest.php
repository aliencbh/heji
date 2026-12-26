<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

test('deleting an account removes its other sessions and reset tokens', function () {
    $user = User::factory()->create();

    DB::table('sessions')->insert([
        [
            'id' => 'profile-delete-session-one',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'fixture',
            'payload' => 'fixture',
            'last_activity' => now()->timestamp,
        ],
        [
            'id' => 'profile-delete-session-two',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'fixture',
            'payload' => 'fixture',
            'last_activity' => now()->timestamp,
        ],
    ]);
    DB::table('password_reset_tokens')->insert([
        'email' => $user->email,
        'token' => 'profile-delete-token',
        'created_at' => now(),
    ]);

    $this->actingAs($user)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertRedirect(route('home'));

    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and(DB::table('password_reset_tokens')->where('email', $user->email)->exists())->toBeFalse()
        ->and($user->fresh())->toBeNull();
});

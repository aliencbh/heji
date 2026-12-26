<?php

use App\Models\User;

test('successful password login rotates the session identifier', function () {
    $user = User::factory()->create();

    // Establish an anonymous session before authentication to model a fixation attempt.
    $this->get(route('login'));
    $before = $this->app['session']->getId();

    $response = $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'password',
    ]);

    $response->assertRedirect();
    $this->assertAuthenticatedAs($user);
    expect($this->app['session']->getId())->not->toBe($before);
});

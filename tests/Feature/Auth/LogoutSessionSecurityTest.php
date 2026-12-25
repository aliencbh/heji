<?php

use App\Models\User;

test('logout invalidates the session and regenerates the CSRF token', function () {
    $user = User::factory()->create();

    // Establish an authenticated session before recording its identifiers.
    $this->actingAs($user)->get(route('dashboard'));

    $beforeSessionId = $this->app['session']->getId();
    $beforeToken = $this->app['session']->token();

    $this->post(route('logout'))
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect($this->app['session']->getId())->not->toBe($beforeSessionId)
        ->and($this->app['session']->token())->not->toBe($beforeToken);
});

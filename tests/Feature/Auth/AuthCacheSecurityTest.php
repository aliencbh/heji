<?php

test('Fortify authentication and password reset pages are private and uncacheable', function () {
    $this->withoutVite();

    foreach ([
        route('login'),
        route('password.request'),
        route('password.reset', [
            'token' => 'fixture-token',
            'email' => 'fixture@example.com',
        ]),
    ] as $url) {
        $this->get($url)
            ->assertOk()
            ->assertHeaderContains('Cache-Control', 'private')
            ->assertHeaderContains('Cache-Control', 'no-store');
    }
});

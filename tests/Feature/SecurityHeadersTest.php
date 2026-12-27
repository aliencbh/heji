<?php

it('adds baseline browser security headers to HTTP responses', function () {
    $this->get('/up')
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
});

it('adds HSTS to secure production responses', function () {
    $originalEnvironment = $this->app->environment();
    $originalConfigEnvironment = config('app.env');
    $originalUrl = config('app.url');

    try {
        $this->app->instance('env', 'production');
        config([
            'app.env' => 'production',
            'app.url' => 'https://localhost',
        ]);

        $this->get('https://localhost/up')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    } finally {
        $this->app->instance('env', $originalEnvironment);
        config([
            'app.env' => $originalConfigEnvironment,
            'app.url' => $originalUrl,
        ]);
    }
});

<?php

use Tests\common\Support\TestDatabaseGuard;

it('accepts only the dedicated local testing configuration', function () {
    $connection = ['driver' => 'pgsql', 'host' => '127.0.0.1', 'database' => 'heji_testing', 'username' => 'heji_testing', 'url' => ''];

    TestDatabaseGuard::assertSafe('testing', '.env.testing', false, 'pgsql', $connection);

    expect(true)->toBeTrue();
});

it('rejects unsafe database configuration', function (string $environment, string $file, bool $cached, string $default, array $overrides) {
    $connection = array_replace(['driver' => 'pgsql', 'host' => '127.0.0.1', 'database' => 'heji_testing', 'username' => 'heji_testing', 'url' => ''], $overrides);

    expect(fn () => TestDatabaseGuard::assertSafe($environment, $file, $cached, $default, $connection))->toThrow(RuntimeException::class);
})->with([
    'production' => ['production', '.env.testing', false, 'pgsql', []],
    'wrong env file' => ['testing', '.env.shop', false, 'pgsql', []],
    'cached config' => ['testing', '.env.testing', true, 'pgsql', []],
    'wrong default' => ['testing', '.env.testing', false, 'sqlite', []],
    'wrong driver' => ['testing', '.env.testing', false, 'pgsql', ['driver' => 'sqlite']],
    'remote host' => ['testing', '.env.testing', false, 'pgsql', ['host' => 'db.example.test']],
    'production database' => ['testing', '.env.testing', false, 'pgsql', ['database' => 'heji_shop']],
    'privileged user' => ['testing', '.env.testing', false, 'pgsql', ['username' => 'postgres']],
    'connection URL' => ['testing', '.env.testing', false, 'pgsql', ['url' => 'pgsql://localhost/heji_shop']],
    'read override' => ['testing', '.env.testing', false, 'pgsql', ['read' => ['host' => 'db.example.test']]],
    'write override' => ['testing', '.env.testing', false, 'pgsql', ['write' => ['host' => 'db.example.test']]],
]);

it('accepts the actual test database identity', function () {
    TestDatabaseGuard::assertIdentity('heji_testing', 'heji_testing');

    expect(true)->toBeTrue();
});

it('rejects a mismatched actual database identity', function (string $database, string $user) {
    expect(fn () => TestDatabaseGuard::assertIdentity($database, $user))->toThrow(RuntimeException::class);
})->with([
    ['heji_shop', 'heji_testing'],
    ['heji_testing', 'postgres'],
]);

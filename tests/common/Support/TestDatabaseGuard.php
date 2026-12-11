<?php

namespace Tests\common\Support;

use RuntimeException;

final class TestDatabaseGuard
{
    /**
     * @param  array<string, mixed>  $connection
     */
    public static function assertSafe(string $environment, string $environmentFile, bool $cached, string $default, array $connection): void
    {
        if ($environment !== 'testing' || $environmentFile !== '.env.testing' || $cached
            || $default !== 'pgsql'
            || ($connection['driver'] ?? null) !== 'pgsql'
            || ($connection['host'] ?? null) !== '127.0.0.1'
            || ($connection['database'] ?? null) !== 'heji_testing'
            || ($connection['username'] ?? null) !== 'heji_testing'
            || ! in_array($connection['url'] ?? null, [null, ''], true)
            || isset($connection['read']) || isset($connection['write'])) {
            throw new RuntimeException('Unsafe test database configuration. Tests require an uncached .env.testing and local PostgreSQL heji_testing database and role.');
        }
    }

    public static function assertIdentity(string $database, string $user): void
    {
        if ($database !== 'heji_testing' || $user !== 'heji_testing') {
            throw new RuntimeException('Unexpected PostgreSQL database or user. Testing stopped before migrations.');
        }
    }
}

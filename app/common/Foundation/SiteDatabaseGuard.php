<?php

namespace App\common\Foundation;

use RuntimeException;

final class SiteDatabaseGuard
{
    private const POSTGRES_PORT = 5433;

    private const DOCKER_POSTGRES_PORT = 5432;

    public static function expectedIdentity(SiteProfile $profile): string
    {
        return 'heji_'.str_replace('.', '_', $profile->value);
    }

    /**
     * Validate resolved Laravel configuration, including cached configuration.
     * No database connection is opened and no secrets are included in errors.
     */
    public static function assertSafe(SiteProfile $profile, mixed $default, mixed $connection): void
    {
        $identity = self::expectedIdentity($profile);
        $mode = getenv('HEJI_DOCKER_NETWORK', true);
        $expectedPort = match ($mode) {
            false, '0' => self::POSTGRES_PORT,
            '1' => self::DOCKER_POSTGRES_PORT,
            default => throw new RuntimeException('Invalid HEJI_DOCKER_NETWORK. Bootstrap stopped.'),
        };

        if ($default !== 'pgsql' || ! is_array($connection)
            || ($connection['driver'] ?? null) !== 'pgsql'
            || ($connection['database'] ?? null) !== $identity
            || ($connection['username'] ?? null) !== $identity
            || ! in_array($connection['url'] ?? null, [null, ''], true)
            || array_diff(array_keys($connection), [
                'driver', 'url', 'host', 'port', 'database', 'username', 'password',
                'charset', 'prefix', 'prefix_indexes', 'search_path', 'sslmode', 'options',
            ]) !== []
            || ! in_array($connection['charset'] ?? 'utf8', ['utf8', 'UTF8'], true)
            || ($connection['search_path'] ?? 'public') !== 'public'
            || ($connection['prefix'] ?? '') !== ''
            || ! in_array($connection['sslmode'] ?? 'prefer', [
                'disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full',
            ], true)
            || ! empty($connection['options'])
            || ! is_string($connection['password'] ?? null)
            || trim($connection['password']) === ''
            || ! is_string($connection['host'] ?? null)
            || preg_match('/\A[A-Za-z0-9.:[\]_-]+\z/', $connection['host']) !== 1
            || ($mode === '1' && $connection['host'] !== 'postgresql')
            || ! self::validPort($connection['port'] ?? null, $expectedPort)) {
            throw new RuntimeException('Site database configuration mismatch. Expected dedicated PostgreSQL database and role for '.$profile->value.'. Bootstrap stopped.');
        }
    }

    private static function validPort(mixed $port, int $expectedPort): bool
    {
        return (is_int($port) || (is_string($port) && ctype_digit($port)))
            && (int) $port === $expectedPort;
    }
}

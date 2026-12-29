<?php

namespace App\common\Foundation;

use RuntimeException;

final class SiteRedisGuard
{
    public static function expectedDatabase(SiteProfile $profile): int
    {
        return match ($profile) {
            SiteProfile::Shop => 0,
            SiteProfile::ShopDev => 2,
            SiteProfile::Stock => 4,
            SiteProfile::StockDev => 6,
            SiteProfile::Recipe => 8,
            SiteProfile::RecipeDev => 10,
        };
    }

    /**
     * Validate the selected standalone Redis topology before providers load.
     * This is a configuration check, not a connection or server authorization test.
     */
    public static function assertSafe(SiteProfile $profile, mixed $redis, string $sqlPassword): void
    {
        $identity = SiteDatabaseGuard::expectedIdentity($profile);
        $database = self::expectedDatabase($profile);
        $error = 'Site Redis configuration mismatch. Bootstrap stopped.';
        $expectedHost = match (getenv('HEJI_DOCKER_NETWORK', true)) {
            false, '0' => '127.0.0.1',
            '1' => $profile->isDevelopment() ? 'redis-dev' : 'redis',
            default => throw new RuntimeException('Invalid HEJI_DOCKER_NETWORK. Bootstrap stopped.'),
        };

        if (! is_array($redis)
            || array_diff(array_keys($redis), ['client', 'options', 'default', 'cache']) !== []
            || ($redis['client'] ?? null) !== 'phpredis'
            || ! is_array($options = $redis['options'] ?? null)
            || array_diff(array_keys($options), ['cluster', 'prefix', 'persistent']) !== []
            || ($options['cluster'] ?? null) !== 'redis'
            || ($options['prefix'] ?? null) !== $identity.':'
            || ($options['persistent'] ?? null) !== false) {
            throw new RuntimeException($error);
        }

        foreach (['default' => $database, 'cache' => $database + 1] as $name => $index) {
            $connection = $redis[$name] ?? null;
            if (! is_array($connection)
                || array_diff(array_keys($connection), [
                    'url', 'host', 'username', 'password', 'port', 'database',
                    'max_retries', 'backoff_algorithm', 'backoff_base', 'backoff_cap',
                ]) !== []
                || ! in_array($connection['url'] ?? null, [null, ''], true)
                || ($connection['host'] ?? null) !== $expectedHost
                || ! in_array($connection['port'] ?? null, [6379, '6379'], true)
                || ($connection['username'] ?? null) !== $identity
                || ! in_array($connection['database'] ?? null, [$index, (string) $index], true)
                || ! is_string($password = $connection['password'] ?? null)
                || strlen($password) < 32
                || trim($password) === ''
                || str_contains($password, "\0")
                || $password === $sqlPassword
                || ! self::validRetrySettings($connection)) {
                throw new RuntimeException($error);
            }
        }

        if ($redis['default']['password'] !== $redis['cache']['password']) {
            throw new RuntimeException($error);
        }
    }

    /**
     * @param  array<array-key, mixed>  $connection
     */
    private static function validRetrySettings(array $connection): bool
    {
        $retries = $connection['max_retries'] ?? 3;
        $base = $connection['backoff_base'] ?? 100;
        $cap = $connection['backoff_cap'] ?? 1000;

        return self::integerInRange($retries, 0, 10)
            && self::integerInRange($base, 1, 60000)
            && self::integerInRange($cap, 1, 60000)
            && (int) $base <= (int) $cap
            && in_array($connection['backoff_algorithm'] ?? 'decorrelated_jitter', [
                'default', 'decorrelated_jitter', 'equal_jitter', 'exponential', 'uniform', 'constant',
            ], true);
    }

    private static function integerInRange(mixed $value, int $minimum, int $maximum): bool
    {
        return (is_int($value) || (is_string($value) && ctype_digit($value)))
            && (int) $value >= $minimum && (int) $value <= $maximum;
    }
}

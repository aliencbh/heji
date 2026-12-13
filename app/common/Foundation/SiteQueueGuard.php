<?php

namespace App\common\Foundation;

use RuntimeException;

final class SiteQueueGuard
{
    /**
     * Validate the selected site's resolved queue configuration before providers load.
     * SQL and Redis identities are validated by their respective guards.
     * This does not restrict explicit job or worker overrides at runtime.
     */
    public static function assertSafe(SiteProfile $profile, mixed $queue): void
    {
        $error = 'Site queue configuration mismatch. Bootstrap stopped.';

        if (! is_array($queue)
            || ($queue['default'] ?? null) !== 'redis'
            || ! is_array($connections = $queue['connections'] ?? null)
            || ! self::matches($connections['redis'] ?? null, [
                'driver' => 'redis',
                'connection' => 'default',
                'queue' => SiteDatabaseGuard::expectedIdentity($profile),
                'retry_after' => 90,
                'block_for' => null,
                'after_commit' => true,
            ])
            || ! self::matches($queue['failed'] ?? null, [
                'driver' => 'database-uuids',
                'database' => 'pgsql',
                'table' => 'failed_jobs',
            ])
            || ! self::matches($queue['batching'] ?? null, [
                'database' => 'pgsql',
                'table' => 'job_batches',
            ])) {
            throw new RuntimeException($error);
        }
    }

    /**
     * Require every expected field, including explicit null, and reject extra fields.
     *
     * @param  array<string, mixed>  $expected
     */
    private static function matches(mixed $actual, array $expected): bool
    {
        if (! is_array($actual) || count($actual) !== count($expected)) {
            return false;
        }

        foreach ($expected as $key => $value) {
            if (! array_key_exists($key, $actual) || $actual[$key] !== $value) {
                return false;
            }
        }

        return true;
    }
}

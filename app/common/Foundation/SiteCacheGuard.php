<?php

namespace App\common\Foundation;

use RuntimeException;

final class SiteCacheGuard
{
    /**
     * Validate the ordinary cache and rate limiter configuration before providers load.
     * SiteRedisGuard validates Redis identity and database mapping separately.
     * This is not a Redis authorization or runtime cache operation check.
     */
    public static function assertSafe(mixed $cache): void
    {
        $error = 'Site cache configuration mismatch. Bootstrap stopped.';

        if (! is_array($cache)
            || ($cache['default'] ?? null) !== 'redis'
            || ($cache['prefix'] ?? null) !== 'cache:'
            || ($cache['serializable_classes'] ?? null) !== false
            || ! in_array($cache['limiter'] ?? null, [null, 'redis'], true)
            || ! is_array($stores = $cache['stores'] ?? null)
            || ! is_array($store = $stores['redis'] ?? null)) {
            throw new RuntimeException($error);
        }

        $expected = [
            'driver' => 'redis',
            'connection' => 'cache',
            'lock_connection' => 'cache',
        ];

        if (count($store) !== count($expected)) {
            throw new RuntimeException($error);
        }

        foreach ($expected as $key => $value) {
            if (($store[$key] ?? null) !== $value) {
                throw new RuntimeException($error);
            }
        }
    }
}

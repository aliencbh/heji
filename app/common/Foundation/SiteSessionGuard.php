<?php

namespace App\common\Foundation;

use RuntimeException;

final class SiteSessionGuard
{
    /**
     * Validate resolved session configuration before service providers are loaded.
     * Redis identity and database mapping are validated by SiteRedisGuard.
     */
    public static function assertSafe(mixed $session, mixed $cache): void
    {
        $error = 'Site session configuration mismatch. Bootstrap stopped.';

        if (! is_array($session)
            || ($session['driver'] ?? null) !== 'redis'
            || ($session['store'] ?? null) !== 'redis_session'
            || ($session['connection'] ?? null) !== 'default'
            || ($session['lifetime'] ?? null) !== 120
            || ($session['encrypt'] ?? null) !== true
            || ($session['serialization'] ?? null) !== 'json'
            || ! in_array($session['prefix'] ?? null, [null, 'session:'], true)
            || ! is_array($cache)
            || ($cache['serializable_classes'] ?? null) !== false
            || ($cache['default'] ?? null) === 'redis_session'
            || ! is_array($stores = $cache['stores'] ?? null)
            || ! is_array($store = $stores['redis_session'] ?? null)) {
            throw new RuntimeException($error);
        }

        $expected = [
            'driver' => 'redis',
            'connection' => 'default',
            'lock_connection' => 'default',
            'prefix' => 'session:',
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

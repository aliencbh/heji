<?php

namespace App\common\Foundation;

use Illuminate\Encryption\Encrypter;
use RuntimeException;

final class SiteCookieGuard
{
    public static function expectedName(SiteProfile $profile): string
    {
        return SiteDatabaseGuard::expectedIdentity($profile).'_session';
    }

    /**
     * Validate resolved configuration, including cached configuration.
     * This does not verify TLS, browser behavior or cross-profile key uniqueness.
     */
    public static function assertSafe(SiteProfile $profile, mixed $session, mixed $app): void
    {
        $error = 'Site cookie configuration mismatch. Bootstrap stopped.';

        if (! is_array($session)
            || ($session['cookie'] ?? null) !== self::expectedName($profile)
            || ! array_key_exists('domain', $session)
            || $session['domain'] !== null
            || ($session['path'] ?? null) !== '/'
            || ($session['secure'] ?? null) !== true
            || ($session['http_only'] ?? null) !== true
            || ($session['same_site'] ?? null) !== 'lax'
            || ($session['partitioned'] ?? null) !== false
            || ! is_array($app)
            || ($app['cipher'] ?? null) !== 'AES-256-CBC'
            || ($app['previous_keys'] ?? null) !== []
            || ! self::validKey($app['key'] ?? null)
            || ! self::validHttpsUrl($app['url'] ?? null)) {
            throw new RuntimeException($error);
        }
    }

    private static function validKey(mixed $key): bool
    {
        if (! is_string($key) || ! str_starts_with($key, 'base64:')) {
            return false;
        }

        $encoded = substr($key, 7);
        $raw = base64_decode($encoded, true);

        return $raw !== false
            && base64_encode($raw) === $encoded
            && Encrypter::supported($raw, 'AES-256-CBC');
    }

    private static function validHttpsUrl(mixed $url): bool
    {
        if (! is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parts = parse_url($url);

        return is_array($parts)
            && ($parts['scheme'] ?? null) === 'https'
            && ! empty($parts['host'])
            && ! array_key_exists('user', $parts)
            && ! array_key_exists('pass', $parts)
            && ! array_key_exists('query', $parts)
            && ! array_key_exists('fragment', $parts);
    }
}

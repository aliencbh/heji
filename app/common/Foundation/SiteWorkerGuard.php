<?php

namespace App\common\Foundation;

use RuntimeException;

final class SiteWorkerGuard
{
    /**
     * Laravel's daemon uses PCNTL to register and reset its per-job alarm.
     * This capability check does not prove that an individual job is time-bounded.
     */
    public static function supportsNativeTimeout(): bool
    {
        return extension_loaded('pcntl')
            && function_exists('pcntl_async_signals')
            && function_exists('pcntl_signal')
            && function_exists('pcntl_alarm');
    }

    public static function assertSafe(string $command, bool $once, bool $supportsNativeTimeout): void
    {
        // Listener uses a separate child-process timeout mechanism. Do not enable
        // it or direct one-shot execution until that execution model is validated.
        if ($command === 'queue:listen' || ($command === 'queue:work' && $once)) {
            throw new RuntimeException('Selected sites require the validated queue worker execution mode.');
        }

        if ($command === 'queue:work' && ! $supportsNativeTimeout) {
            throw new RuntimeException('Selected site queue worker requires PHP PCNTL timeout support.');
        }
    }

    /**
     * Require the selected site's approved daemon settings. Symfony may supply
     * numeric options as integers or canonical decimal strings.
     * This does not validate job-level timeouts or implement process supervision.
     *
     * @param  array<string, mixed>  $options
     */
    public static function assertOptions(SiteProfile $profile, mixed $connection, array $options): void
    {
        $error = 'Selected site queue worker options mismatch. Worker not started.';

        if (! in_array($connection, [null, 'redis'], true)
            || ! array_key_exists('queue', $options)
            || ! in_array($options['queue'], [null, SiteDatabaseGuard::expectedIdentity($profile)], true)
            || ($options['force'] ?? null) !== false
            || ($options['once'] ?? null) !== false
            || ($options['daemon'] ?? null) !== false) {
            throw new RuntimeException($error);
        }

        // Reject the deprecated delay option: Laravel takes max(backoff, delay).
        foreach ([
            'timeout' => 60,
            'tries' => 3,
            'backoff' => 10,
            'delay' => 0,
            'sleep' => 3,
            'memory' => 128,
            'max-jobs' => 1000,
            'max-time' => 3600,
            'rest' => 0,
        ] as $key => $value) {
            if (! in_array($options[$key] ?? null, [$value, (string) $value], true)) {
                throw new RuntimeException($error);
            }
        }
    }
}

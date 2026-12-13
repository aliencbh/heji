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
}

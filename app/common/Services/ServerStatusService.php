<?php

namespace App\common\Services;

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use InvalidArgumentException;
use Throwable;

final class ServerStatusService
{
    /** @return array<string, mixed> */
    public function snapshot(): array
    {
        return [
            'server_time' => now()->utc()->toIso8601String(),
            'hostname' => $this->hostname(),
            'os' => PHP_OS_FAMILY.' '.php_uname('s').' '.php_uname('r'),
            'php_version' => PHP_VERSION,
            'laravel_version' => Application::VERSION,
            'cpu' => $this->cpu(),
            'memory' => $this->memory(),
            'disk' => $this->disk(),
            'database' => $this->probeDatabase(),
            'redis' => $this->probeRedis(),
        ];
    }

    public function payload(int $bytes): string
    {
        if ($bytes < 16_384 || $bytes > 1_048_576) {
            throw new InvalidArgumentException('网络测速大小超出允许范围。');
        }

        return str_repeat('0', $bytes);
    }

    /** @return array{load_1m: float|null, load_5m: float|null, load_15m: float|null, cores: int} */
    private function cpu(): array
    {
        $load = function_exists('sys_getloadavg') ? sys_getloadavg() : false;

        return [
            ...$this->cpuLoads($load),
            'cores' => $this->cpuCores(),
        ];
    }

    /**
     * @param  array{float, float, float}|false  $load
     * @return array{load_1m: float|null, load_5m: float|null, load_15m: float|null}
     */
    private function cpuLoads(array|false $load): array
    {
        return [
            'load_1m' => $load === false ? null : $load[0],
            'load_5m' => $load === false ? null : $load[1],
            'load_15m' => $load === false ? null : $load[2],
        ];
    }

    /** @return array{total_bytes: int|null, available_bytes: int|null, used_percent: float|null} */
    private function memory(): array
    {
        $contents = is_readable('/proc/meminfo') ? file_get_contents('/proc/meminfo') : false;
        if (! is_string($contents)
            || preg_match('/^MemTotal:\s+(\d+)\s+kB$/m', $contents, $total) !== 1
            || preg_match('/^MemAvailable:\s+(\d+)\s+kB$/m', $contents, $available) !== 1) {
            return ['total_bytes' => null, 'available_bytes' => null, 'used_percent' => null];
        }

        $totalBytes = (int) $total[1] * 1024;
        $availableBytes = (int) $available[1] * 1024;

        return [
            'total_bytes' => $totalBytes,
            'available_bytes' => $availableBytes,
            'used_percent' => $totalBytes > 0 ? round((1 - ($availableBytes / $totalBytes)) * 100, 2) : null,
        ];
    }

    /** @return array{total_bytes: int|null, free_bytes: int|null, used_percent: float|null} */
    private function disk(): array
    {
        return $this->diskMetrics(
            @disk_total_space(base_path()),
            @disk_free_space(base_path()),
        );
    }

    /** @return array{total_bytes: int|null, free_bytes: int|null, used_percent: float|null} */
    private function diskMetrics(float|false $total, float|false $free): array
    {
        if ($total === false || $free === false || $total < 1) {
            return ['total_bytes' => null, 'free_bytes' => null, 'used_percent' => null];
        }

        return [
            'total_bytes' => (int) $total,
            'free_bytes' => (int) $free,
            'used_percent' => round((1 - ((int) $free / (int) $total)) * 100, 2),
        ];
    }

    /** @return array{ok: bool, latency_ms: float|null} */
    private function probeDatabase(): array
    {
        $started = hrtime(true);
        try {
            DB::connection()->selectOne('select 1');

            return ['ok' => true, 'latency_ms' => $this->millisecondsSince($started)];
        } catch (Throwable) {
            return ['ok' => false, 'latency_ms' => null];
        }
    }

    /** @return array{ok: bool, latency_ms: float|null} */
    private function probeRedis(): array
    {
        $started = hrtime(true);
        try {
            Redis::connection('default')->ping();

            return ['ok' => true, 'latency_ms' => $this->millisecondsSince($started)];
        } catch (Throwable) {
            return ['ok' => false, 'latency_ms' => null];
        }
    }

    private function hostname(): string
    {
        $hostname = gethostname();

        return is_string($hostname) && $hostname !== '' ? substr($hostname, 0, 128) : 'unknown';
    }

    private function cpuCores(): int
    {
        $contents = is_readable('/proc/cpuinfo') ? file_get_contents('/proc/cpuinfo') : false;

        return is_string($contents) ? max(1, (int) preg_match_all('/^processor\s*:/m', $contents)) : 1;
    }

    private function millisecondsSince(int $started): float
    {
        return round((hrtime(true) - $started) / 1_000_000, 2);
    }
}

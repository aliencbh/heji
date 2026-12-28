<?php

use App\common\Services\ServerStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

it('returns non-sensitive server metrics and service probe fields', function () {
    $status = app(ServerStatusService::class)->snapshot();

    expect($status)->toHaveKeys(['server_time', 'hostname', 'os', 'php_version', 'laravel_version', 'cpu', 'memory', 'disk', 'database', 'redis'])
        ->and($status['hostname'])->not->toBe('')
        ->and($status['cpu'])->toHaveKeys(['load_1m', 'load_5m', 'load_15m', 'cores'])
        ->and($status['memory'])->toHaveKeys(['total_bytes', 'available_bytes', 'used_percent'])
        ->and($status['disk'])->toHaveKeys(['total_bytes', 'free_bytes', 'used_percent'])
        ->and($status['database'])->toHaveKeys(['ok', 'latency_ms'])
        ->and($status['redis'])->toHaveKeys(['ok', 'latency_ms']);
});

it('creates an exact bounded network payload and rejects unsafe sizes', function () {
    $service = app(ServerStatusService::class);

    expect(strlen($service->payload(16384)))->toBe(16384)
        ->and(fn () => $service->payload(16383))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $service->payload(1048577))->toThrow(InvalidArgumentException::class);
});

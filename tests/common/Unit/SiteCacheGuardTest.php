<?php

use App\common\Foundation\SiteCacheGuard;

function hejiValidCacheGuardConfiguration(): array
{
    return [
        'default' => 'redis',
        'prefix' => 'cache:',
        'serializable_classes' => false,
        'stores' => [
            'redis' => [
                'driver' => 'redis',
                'connection' => 'cache',
                'lock_connection' => 'cache',
            ],
            'redis_session' => [
                'driver' => 'redis',
                'connection' => 'default',
                'lock_connection' => 'default',
                'prefix' => 'session:',
            ],
        ],
    ];
}

it('accepts the ordinary Redis cache and its separate lock connection', function () {
    $cache = hejiValidCacheGuardConfiguration();

    SiteCacheGuard::assertSafe($cache);
    $cache['limiter'] = null;
    SiteCacheGuard::assertSafe($cache);
    $cache['limiter'] = 'redis';
    $cache['stores']['redis'] = array_reverse($cache['stores']['redis'], true);
    SiteCacheGuard::assertSafe($cache);

    expect(true)->toBeTrue();
});

it('rejects unsafe ordinary cache or limiter settings', function (string $field, mixed $value) {
    $cache = hejiValidCacheGuardConfiguration();
    $cache[$field] = $value;

    expect(fn () => SiteCacheGuard::assertSafe($cache))
        ->toThrow(RuntimeException::class, 'Site cache configuration mismatch');
})->with([
    'array store' => ['default', 'array'],
    'database store' => ['default', 'database'],
    'session store' => ['default', 'redis_session'],
    'missing default' => ['default', null],
    'old prefix' => ['prefix', 'heji_shop_cache_'],
    'session prefix' => ['prefix', 'session:'],
    'empty prefix' => ['prefix', ''],
    'null prefix' => ['prefix', null],
    'unsafe deserialization' => ['serializable_classes', true],
    'string deserialization policy' => ['serializable_classes', 'false'],
    'missing deserialization policy' => ['serializable_classes', null],
    'array limiter' => ['limiter', 'array'],
    'session limiter' => ['limiter', 'redis_session'],
    'null driver limiter' => ['limiter', 'null'],
    'empty limiter' => ['limiter', ''],
    'malformed limiter' => ['limiter', false],
    'missing stores' => ['stores', null],
    'missing redis store' => ['stores', []],
    'malformed redis store' => ['stores', ['redis' => false]],
]);

it('rejects unsafe Redis cache store fields', function (string $field, mixed $value) {
    $cache = hejiValidCacheGuardConfiguration();
    $cache['stores']['redis'][$field] = $value;

    expect(fn () => SiteCacheGuard::assertSafe($cache))
        ->toThrow(RuntimeException::class, 'Site cache configuration mismatch');
})->with([
    'wrong driver' => ['driver', 'array'],
    'wrong connection' => ['connection', 'default'],
    'missing connection' => ['connection', null],
    'wrong lock connection' => ['lock_connection', 'default'],
    'missing lock connection' => ['lock_connection', null],
    'store prefix override' => ['prefix', 'session:'],
    'unexpected options' => ['options', []],
]);

it('rejects absent required Redis cache store fields', function (string $field) {
    $cache = hejiValidCacheGuardConfiguration();
    unset($cache['stores']['redis'][$field]);

    expect(fn () => SiteCacheGuard::assertSafe($cache))
        ->toThrow(RuntimeException::class, 'Site cache configuration mismatch');
})->with(['driver', 'connection', 'lock_connection']);

it('rejects missing or malformed cache configuration', function (mixed $value) {
    expect(fn () => SiteCacheGuard::assertSafe($value))
        ->toThrow(RuntimeException::class, 'Site cache configuration mismatch');
})->with([
    'null' => [null],
    'false' => [false],
    'empty array' => [[]],
    'string' => ['redis'],
]);

<?php

use App\common\Foundation\SiteSessionGuard;

function hejiValidSessionGuardConfiguration(): array
{
    return [
        [
            'driver' => 'redis',
            'store' => 'redis_session',
            'connection' => 'default',
            'lifetime' => 120,
            'encrypt' => true,
            'serialization' => 'json',
        ],
        [
            'default' => 'redis',
            'serializable_classes' => false,
            'stores' => [
                'redis_session' => [
                    'driver' => 'redis',
                    'connection' => 'default',
                    'lock_connection' => 'default',
                    'prefix' => 'session:',
                ],
            ],
        ],
    ];
}

it('accepts the dedicated Session configuration', function () {
    [$session, $cache] = hejiValidSessionGuardConfiguration();

    SiteSessionGuard::assertSafe($session, $cache);
    $session['prefix'] = 'session:';
    $cache['stores']['redis_session'] = array_reverse($cache['stores']['redis_session'], true);
    SiteSessionGuard::assertSafe($session, $cache);

    expect(true)->toBeTrue();
});

it('rejects unsafe Session fields', function (string $field, mixed $value) {
    [$session, $cache] = hejiValidSessionGuardConfiguration();
    $session[$field] = $value;

    expect(fn () => SiteSessionGuard::assertSafe($session, $cache))
        ->toThrow(RuntimeException::class, 'Site session configuration mismatch');
})->with([
    'database driver' => ['driver', 'database'],
    'array driver' => ['driver', 'array'],
    'missing store' => ['store', null],
    'ordinary store' => ['store', 'redis'],
    'wrong connection' => ['connection', 'cache'],
    'missing connection' => ['connection', null],
    'short lifetime' => ['lifetime', 1],
    'long lifetime' => ['lifetime', 1440],
    'string lifetime' => ['lifetime', '120'],
    'disabled encryption' => ['encrypt', false],
    'string encryption' => ['encrypt', 'true'],
    'PHP serialization' => ['serialization', 'php'],
    'foreign prefix' => ['prefix', 'cache:'],
    'empty prefix' => ['prefix', ''],
]);

it('rejects unsafe dedicated cache store fields', function (string $field, mixed $value) {
    [$session, $cache] = hejiValidSessionGuardConfiguration();
    $cache['stores']['redis_session'][$field] = $value;

    expect(fn () => SiteSessionGuard::assertSafe($session, $cache))
        ->toThrow(RuntimeException::class, 'Site session configuration mismatch');
})->with([
    'wrong driver' => ['driver', 'array'],
    'wrong connection' => ['connection', 'cache'],
    'wrong lock connection' => ['lock_connection', 'cache'],
    'wrong prefix' => ['prefix', 'ordinary:'],
    'null prefix' => ['prefix', null],
    'unexpected option' => ['options', []],
]);

it('rejects unsafe cache configuration', function (string $field, mixed $value) {
    [$session, $cache] = hejiValidSessionGuardConfiguration();
    $cache[$field] = $value;

    expect(fn () => SiteSessionGuard::assertSafe($session, $cache))
        ->toThrow(RuntimeException::class, 'Site session configuration mismatch');
})->with([
    'session store as default' => ['default', 'redis_session'],
    'unsafe cache deserialization' => ['serializable_classes', true],
    'missing serialization policy' => ['serializable_classes', null],
    'missing stores' => ['stores', null],
    'missing dedicated store' => ['stores', []],
    'invalid dedicated store' => ['stores', ['redis_session' => false]],
]);

it('rejects missing or malformed Session or cache configuration', function (mixed $value) {
    [$session, $cache] = hejiValidSessionGuardConfiguration();

    expect(fn () => SiteSessionGuard::assertSafe($value, $cache))
        ->toThrow(RuntimeException::class, 'Site session configuration mismatch')
        ->and(fn () => SiteSessionGuard::assertSafe($session, $value))
        ->toThrow(RuntimeException::class, 'Site session configuration mismatch');
})->with([
    'null' => [null],
    'false' => [false],
    'empty array' => [[]],
    'string' => ['redis'],
]);

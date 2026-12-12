<?php

use App\common\Foundation\SiteProfile;
use App\common\Foundation\SiteRedisGuard;

function hejiRedisGuardFixture(string $identity = 'heji_shop_dev', int $index = 2): array
{
    $connection = [
        'url' => null,
        'host' => '127.0.0.1',
        'port' => '6379',
        'username' => $identity,
        'password' => 'fixture-redis-password-only-0123456789',
        'max_retries' => '3',
        'backoff_algorithm' => 'decorrelated_jitter',
        'backoff_base' => 100,
        'backoff_cap' => 1000,
    ];

    return [
        'client' => 'phpredis',
        'options' => ['cluster' => 'redis', 'prefix' => $identity.':', 'persistent' => false],
        'default' => $connection + ['database' => (string) $index],
        'cache' => $connection + ['database' => $index + 1],
    ];
}

it('accepts the exact standalone Redis mapping for every site', function (string $profile, string $identity, int $index) {
    $site = SiteProfile::from($profile);
    expect(SiteRedisGuard::expectedDatabase($site))->toBe($index);
    SiteRedisGuard::assertSafe($site, hejiRedisGuardFixture($identity, $index), 'sql-fixture');
})->with([
    ['shop', 'heji_shop', 0],
    ['shop.dev', 'heji_shop_dev', 2],
    ['stock', 'heji_stock', 4],
    ['stock.dev', 'heji_stock_dev', 6],
    ['recipe', 'heji_recipe', 8],
    ['recipe.dev', 'heji_recipe_dev', 10],
]);

it('rejects unsafe or unexpected Redis configuration', function (array $override) {
    $redis = array_replace_recursive(hejiRedisGuardFixture(), $override);

    expect(fn () => SiteRedisGuard::assertSafe(SiteProfile::ShopDev, $redis, 'sql-fixture'))
        ->toThrow(RuntimeException::class, 'Site Redis configuration mismatch');
})->with([
    'alternate client' => [['client' => 'predis']],
    'extra named connection' => [['other' => []]],
    'cluster connection' => [['clusters' => ['default' => []]]],
    'cluster mode' => [['options' => ['cluster' => 'predis']]],
    'wrong prefix' => [['options' => ['prefix' => 'heji_shop:']]],
    'persistent' => [['options' => ['persistent' => true]]],
    'string false' => [['options' => ['persistent' => 'false']]],
    'global identity override' => [['options' => ['username' => 'heji_admin']]],
    'global serializer override' => [['options' => ['serializer' => 1]]],
    'URL override' => [['default' => ['url' => 'redis://example.invalid/0']]],
    'remote host' => [['cache' => ['host' => 'example.invalid']]],
    'socket scheme' => [['default' => ['host' => 'unix:///tmp/redis.sock']]],
    'wrong port' => [['default' => ['port' => 6380]]],
    'boolean port' => [['default' => ['port' => true]]],
    'wrong account' => [['default' => ['username' => 'heji_admin']]],
    'default account' => [['cache' => ['username' => 'default']]],
    'wrong database' => [['default' => ['database' => 0]]],
    'wrong cache database' => [['cache' => ['database' => 2]]],
    'reserved database' => [['cache' => ['database' => 15]]],
    'database coercion' => [['default' => ['database' => '2x']]],
    'boolean database' => [['default' => ['database' => true]]],
    'blank password' => [['default' => ['password' => '']]],
    'whitespace password' => [['default' => ['password' => str_repeat(' ', 32)]]],
    'short password' => [['cache' => ['password' => 'short']]],
    'null password' => [['cache' => ['password' => null]]],
    'NUL password' => [['default' => ['password' => str_repeat('x', 32)."\0"]]],
    'different passwords' => [['cache' => ['password' => str_repeat('x', 32)]]],
    'connection prefix override' => [['default' => ['prefix' => 'other:']]],
    'connection options override' => [['cache' => ['options' => ['database' => 0]]]],
    'connection scheme override' => [['default' => ['scheme' => 'tls']]],
    'negative retries' => [['default' => ['max_retries' => -1]]],
    'excess retries' => [['default' => ['max_retries' => 11]]],
    'invalid retry type' => [['default' => ['max_retries' => true]]],
    'invalid algorithm' => [['cache' => ['backoff_algorithm' => 'unknown']]],
    'negative backoff' => [['cache' => ['backoff_base' => 0]]],
    'backoff over cap' => [['cache' => ['backoff_base' => 2000]]],
    'excess backoff cap' => [['cache' => ['backoff_cap' => 60001]]],
]);

it('rejects absent or malformed Redis configuration', function (mixed $redis) {
    expect(fn () => SiteRedisGuard::assertSafe(SiteProfile::ShopDev, $redis, 'sql-fixture'))
        ->toThrow(RuntimeException::class, 'Site Redis configuration mismatch');
})->with([[null], [false], [[]], [['client' => 'phpredis']]]);

it('rejects password reuse with the validated SQL connection without leaking the password', function () {
    $redis = hejiRedisGuardFixture();
    $password = $redis['default']['password'];

    try {
        SiteRedisGuard::assertSafe(SiteProfile::ShopDev, $redis, $password);
        test()->fail('Unsafe Redis configuration was accepted.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('Site Redis configuration mismatch. Bootstrap stopped.')
            ->not->toContain($password);
    }
});

it('accepts empty URLs and bounded integer retry settings', function () {
    $redis = hejiRedisGuardFixture();
    $redis['default']['url'] = '';
    $redis['default']['port'] = 6379;
    $redis['default']['max_retries'] = 0;
    $redis['cache']['max_retries'] = 10;
    $redis['cache']['backoff_base'] = '1';
    $redis['cache']['backoff_cap'] = '60000';

    SiteRedisGuard::assertSafe(SiteProfile::ShopDev, $redis, 'sql-fixture');
    expect(SiteRedisGuard::expectedDatabase(SiteProfile::ShopDev))->toBe(2);
});

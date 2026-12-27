<?php

use App\common\Foundation\SiteDatabaseGuard;
use App\common\Foundation\SiteProfile;

it('accepts the dedicated PostgreSQL identity for each site', function (string $name, string $identity) {
    $profile = SiteProfile::from($name);

    expect(SiteDatabaseGuard::expectedIdentity($profile))->toBe($identity);
    SiteDatabaseGuard::assertSafe($profile, 'pgsql', [
        'driver' => 'pgsql',
        'database' => $identity,
        'username' => $identity,
        'password' => 'fixture-only',
        'host' => '127.0.0.1',
        'port' => '5433',
        'url' => null,
    ]);
})->with([
    ['shop', 'heji_shop'],
    ['shop.dev', 'heji_shop_dev'],
    ['stock', 'heji_stock'],
    ['stock.dev', 'heji_stock_dev'],
    ['recipe', 'heji_recipe'],
    ['recipe.dev', 'heji_recipe_dev'],
]);

it('rejects unsafe SQL connection settings', function (mixed $default, array $override) {
    $connection = array_replace([
        'driver' => 'pgsql',
        'database' => 'heji_shop_dev',
        'username' => 'heji_shop_dev',
        'password' => 'fixture-secret-not-for-errors',
        'host' => '127.0.0.1',
        'port' => 5433,
        'url' => '',
    ], $override);

    expect(fn () => SiteDatabaseGuard::assertSafe(SiteProfile::ShopDev, $default, $connection))
        ->toThrow(RuntimeException::class, 'Site database configuration mismatch');
})->with([
    ['sqlite', []],
    ['pgsql', ['driver' => 'mysql']],
    ['pgsql', ['database' => 'heji_shop']],
    ['pgsql', ['database' => 'heji_stock_dev']],
    ['pgsql', ['database' => 'heji_testing']],
    ['pgsql', ['username' => 'postgres']],
    ['pgsql', ['username' => 'heji_stock_dev']],
    ['pgsql', ['url' => 'postgresql://localhost/other']],
    ['pgsql', ['read' => ['host' => 'other']]],
    ['pgsql', ['write' => ['host' => 'other']]],
    ['pgsql', ['options' => [1 => true]]],
    ['pgsql', ['connect_via_database' => 'heji_shop']],
    ['pgsql', ['connect_via_port' => 5433]],
    ['pgsql', ['sslmode' => 'prefer;dbname=other']],
    ['pgsql', ['charset' => "utf8';dbname=other"]],
    ['pgsql', ['search_path' => 'other']],
    ['pgsql', ['prefix' => 'other_']],
    ['pgsql', ['password' => '']],
    ['pgsql', ['password' => '   ']],
    ['pgsql', ['password' => null]],
    ['pgsql', ['host' => '']],
    ['pgsql', ['host' => ['localhost']]],
    ['pgsql', ['host' => 'localhost;dbname=other']],
    ['pgsql', ['host' => 'bad host']],
    ['pgsql', ['port' => 0]],
    ['pgsql', ['port' => 5432]],
    ['pgsql', ['port' => 65536]],
    ['pgsql', ['port' => '5433;dbname=other']],
    ['pgsql', ['port' => true]],
]);

it('rejects missing database configuration', function () {
    expect(fn () => SiteDatabaseGuard::assertSafe(SiteProfile::Shop, 'pgsql', null))
        ->toThrow(RuntimeException::class);
});

it('accepts a valid remote hostname and integer port without exposing a connection', function () {
    SiteDatabaseGuard::assertSafe(SiteProfile::Shop, 'pgsql', [
        'driver' => 'pgsql', 'database' => 'heji_shop', 'username' => 'heji_shop',
        'password' => 'fixture-only', 'host' => 'db.example.test', 'port' => 5433,
    ]);

    expect(SiteDatabaseGuard::expectedIdentity(SiteProfile::Shop))->toBe('heji_shop');
});

it('omits the supplied database password from errors', function () {
    try {
        SiteDatabaseGuard::assertSafe(SiteProfile::Shop, 'sqlite', ['password' => 'fixture-secret-not-for-errors']);
        test()->fail('Unsafe configuration was accepted.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->not->toContain('fixture-secret-not-for-errors');
    }
});

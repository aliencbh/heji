<?php

use App\common\Foundation\SiteCookieGuard;
use App\common\Foundation\SiteProfile;

function hejiValidCookieGuardConfiguration(): array
{
    return [
        [
            'cookie' => 'heji_shop_session',
            'domain' => null,
            'path' => '/',
            'secure' => true,
            'http_only' => true,
            'same_site' => 'lax',
            'partitioned' => false,
        ],
        [
            'url' => 'https://example.invalid',
            'cipher' => 'AES-256-CBC',
            'key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'previous_keys' => [],
        ],
    ];
}

it('accepts the exact cookie name and secure configuration for each profile', function (SiteProfile $profile, string $name) {
    [$session, $app] = hejiValidCookieGuardConfiguration();
    $session['cookie'] = $name;

    expect(SiteCookieGuard::expectedName($profile))->toBe($name);
    SiteCookieGuard::assertSafe($profile, $session, $app);
})->with([
    [SiteProfile::Shop, 'heji_shop_session'],
    [SiteProfile::ShopDev, 'heji_shop_dev_session'],
    [SiteProfile::Stock, 'heji_stock_session'],
    [SiteProfile::StockDev, 'heji_stock_dev_session'],
    [SiteProfile::Recipe, 'heji_recipe_session'],
    [SiteProfile::RecipeDev, 'heji_recipe_dev_session'],
]);

it('rejects unsafe cookie configuration', function (string $field, mixed $value) {
    [$session, $app] = hejiValidCookieGuardConfiguration();
    $session[$field] = $value;

    expect(fn () => SiteCookieGuard::assertSafe(SiteProfile::Shop, $session, $app))
        ->toThrow(RuntimeException::class, 'Site cookie configuration mismatch');
})->with([
    'foreign name' => ['cookie', 'heji_stock_session'],
    'development name' => ['cookie', 'heji_shop_dev_session'],
    'empty name' => ['cookie', ''],
    'parent domain' => ['domain', '.example.invalid'],
    'empty domain' => ['domain', ''],
    'path' => ['path', '/admin'],
    'insecure' => ['secure', false],
    'string secure' => ['secure', 'true'],
    'script accessible' => ['http_only', false],
    'string http only' => ['http_only', 'true'],
    'SameSite none' => ['same_site', 'none'],
    'SameSite null' => ['same_site', null],
    'SameSite strict' => ['same_site', 'strict'],
    'partitioned' => ['partitioned', true],
    'string partitioned' => ['partitioned', 'false'],
]);

it('rejects missing required cookie fields', function (string $field) {
    [$session, $app] = hejiValidCookieGuardConfiguration();
    unset($session[$field]);

    expect(fn () => SiteCookieGuard::assertSafe(SiteProfile::Shop, $session, $app))
        ->toThrow(RuntimeException::class, 'Site cookie configuration mismatch');
})->with(['cookie', 'domain', 'path', 'secure', 'http_only', 'same_site', 'partitioned']);

it('rejects unsafe application encryption or URL configuration', function (string $field, mixed $value) {
    [$session, $app] = hejiValidCookieGuardConfiguration();
    $app[$field] = $value;

    expect(fn () => SiteCookieGuard::assertSafe(SiteProfile::Shop, $session, $app))
        ->toThrow(RuntimeException::class, 'Site cookie configuration mismatch');
})->with([
    'cipher' => ['cipher', 'AES-128-CBC'],
    'null key' => ['key', null],
    'empty key' => ['key', ''],
    'raw key' => ['key', str_repeat('x', 32)],
    'invalid base64' => ['key', 'base64:!!!'],
    'short key' => ['key', 'base64:'.base64_encode(str_repeat('x', 16))],
    'noncanonical key' => ['key', 'base64:'.rtrim(base64_encode(str_repeat('x', 32)), '=')],
    'previous key' => ['previous_keys', ['base64:'.base64_encode(str_repeat('x', 32))]],
    'null previous keys' => ['previous_keys', null],
    'HTTP URL' => ['url', 'http://example.invalid'],
    'missing host' => ['url', 'https://'],
    'credentials' => ['url', 'https://user:pass@example.invalid'],
    'query' => ['url', 'https://example.invalid?x=1'],
    'fragment' => ['url', 'https://example.invalid/#x'],
    'null URL' => ['url', null],
]);

it('rejects malformed cookie and application configuration', function (mixed $value) {
    [$session, $app] = hejiValidCookieGuardConfiguration();

    expect(fn () => SiteCookieGuard::assertSafe(SiteProfile::Shop, $value, $app))
        ->toThrow(RuntimeException::class, 'Site cookie configuration mismatch')
        ->and(fn () => SiteCookieGuard::assertSafe(SiteProfile::Shop, $session, $value))
        ->toThrow(RuntimeException::class, 'Site cookie configuration mismatch');
})->with([
    'null' => [null],
    'false' => [false],
    'empty array' => [[]],
    'string' => ['invalid'],
]);

it('never includes the supplied application key in the error', function () {
    [$session, $app] = hejiValidCookieGuardConfiguration();
    $app['key'] = 'secret-fixture-never-display';

    try {
        SiteCookieGuard::assertSafe(SiteProfile::Shop, $session, $app);
        $this->fail('Unsafe key accepted');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('Site cookie configuration mismatch. Bootstrap stopped.')
            ->not->toContain($app['key']);
    }
});

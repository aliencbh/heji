<?php

use App\common\Foundation\SiteProfile;
use Tests\TestCase;

pest()->extend(TestCase::class);

beforeEach(function () {
    config(['app.url' => 'https://portal.example.test']);
});

it('accepts the host assigned to the active site profile', function (SiteProfile $profile, string $host) {
    config(['heji.profile' => $profile->value]);

    $this->get("https://{$host}/up")->assertOk();
})->with([
    'shop production frontend' => [SiteProfile::Shop, 'shop.laravel.frontend'],
    'shop production backend' => [SiteProfile::Shop, 'shop.laravel.backend'],
    'shop development frontend' => [SiteProfile::ShopDev, 'shop.laravel.frontend'],
    'shop development backend' => [SiteProfile::ShopDev, 'shop.laravel.backend'],
    'stock production frontend' => [SiteProfile::Stock, 'stock.laravel.frontend'],
    'stock production backend' => [SiteProfile::Stock, 'stock.laravel.backend'],
    'stock development frontend' => [SiteProfile::StockDev, 'stock.laravel.frontend'],
    'stock development backend' => [SiteProfile::StockDev, 'stock.laravel.backend'],
    'recipe production backend' => [SiteProfile::Recipe, 'recipe.laravel.backend'],
    'recipe development backend' => [SiteProfile::RecipeDev, 'recipe.laravel.backend'],
]);

it('keeps a reserved host with its assigned site even when it is configured as an alias', function (SiteProfile $profile, string $host) {
    config([
        'heji.profile' => $profile->value,
        'app.url' => "https://{$host}",
    ]);

    $this->get("https://{$host}/up")->assertNotFound();
})->with([
    'shop on a stock host' => [SiteProfile::Shop, 'stock.laravel.backend'],
    'stock on a recipe host' => [SiteProfile::StockDev, 'recipe.laravel.backend'],
    'recipe on a shop host' => [SiteProfile::Recipe, 'shop.laravel.frontend'],
]);

it('accepts the exact configured alias and rejects unlisted hosts', function () {
    config([
        'heji.profile' => SiteProfile::ShopDev->value,
        'app.url' => 'https://PORTAL.example.test:8443',
    ]);

    $this->get('https://portal.example.test:8443/up')->assertOk();
    $this->get('https://preview.portal.example.test/up')->assertStatus(400);
    $this->get('https://unlisted.example.test/login')->assertStatus(400);
});

it('requires the configured host when the application runs in production without a profile', function () {
    $this->app->instance('env', 'production');

    $this->get('https://portal.example.test/up')->assertOk();
    $this->get('https://unlisted.example.test/up')->assertStatus(400);
    $this->get('https://shop.laravel.backend/up')->assertNotFound();
});

it('rejects requests when there is no usable configured host in production', function () {
    $this->app->instance('env', 'production');
    config(['app.url' => '/']);

    $this->get('https://portal.example.test/up')->assertStatus(400);
});

it('rejects an invalid selected profile', function () {
    config(['heji.profile' => 'unknown']);

    $this->get('https://portal.example.test/up')->assertStatus(400);
});

it('keeps the unselected local environment usable at its local address', function () {
    $this->app->instance('env', 'local');

    $this->get('http://127.0.0.1/up')->assertOk();
});

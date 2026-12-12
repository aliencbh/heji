<?php

use App\common\Foundation\SiteProfile;

it('resolves every site profile and its exact environment file', function (string $name, string $environment, bool $debug) {
    $profile = SiteProfile::resolve($name);

    expect($profile)->toBeInstanceOf(SiteProfile::class);
    expect($profile->value)->toBe($name);
    expect($profile->environmentFile())->toBe('.env.'.$name);
    expect($profile->isDevelopment())->toBe($debug);
    expect($profile->expectedEnvironment())->toBe($environment);
    expect($profile->cacheFile('cache/config.php'))->toBe('cache/'.$name.'-config.php');
    $profile->assertConfiguration('.env.'.$name, $name, $environment, $debug);
})->with([
    ['shop', 'production', false],
    ['shop.dev', 'local', true],
    ['stock', 'production', false],
    ['stock.dev', 'local', true],
    ['recipe', 'production', false],
    ['recipe.dev', 'local', true],
]);

it('keeps the native Laravel environment when the selector is absent', function () {
    expect(SiteProfile::resolve(false))->toBeNull();
});

it('rejects unknown or unsafe profile selectors', function (string $value) {
    expect(fn () => SiteProfile::resolve($value))->toThrow(RuntimeException::class);
})->with(['', 'SHOP', 'testing', 'local', '../shop', 'shop/../stock', 'shop.dev ', 'production']);

it('rejects mismatched environment and cached configuration', function (string $file, mixed $profile, mixed $environment, mixed $debug) {
    expect(fn () => SiteProfile::Shop->assertConfiguration($file, $profile, $environment, $debug))
        ->toThrow(RuntimeException::class);
})->with([
    ['.env', 'shop', 'production', false],
    ['.env.stock', 'shop', 'production', false],
    ['.env.shop', 'stock', 'production', false],
    ['.env.shop', null, 'production', false],
    ['.env.shop', 'shop', 'local', false],
    ['.env.shop', 'shop', 'production', true],
    ['.env.shop', 'shop', 'production', 'false'],
]);

it('uses distinct names for every Laravel cache type', function () {
    $paths = [];

    foreach (SiteProfile::cases() as $profile) {
        foreach (['config.php', 'routes-v7.php', 'events.php', 'services.php', 'packages.php'] as $file) {
            $paths[] = $profile->cacheFile('cache/'.$file);
        }
    }

    expect(array_unique($paths))->toHaveCount(30);
});

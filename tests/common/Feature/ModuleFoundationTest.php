<?php

use App\common\Providers\ModuleServiceProvider;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

pest()->extend(TestCase::class);

it('registers the module provider', function () {
    expect(app()->getProvider(ModuleServiceProvider::class))->not->toBeNull();
});

it('loads module resources', function (string $module) {
    $viewPath = realpath(resource_path("views/{$module}"));
    $migrationPath = realpath(database_path("{$module}/migrations"));

    expect($viewPath)->not->toBeFalse();
    expect($migrationPath)->not->toBeFalse();
    expect(array_map('realpath', View::getFinder()->getHints()[$module] ?? []))->toContain($viewPath);
    expect(trans("{$module}::module.name", [], 'en'))->toBe($module);
    expect(array_map('realpath', app('migrator')->paths()))->toContain($migrationPath);
    expect(is_file(base_path("routes/{$module}/web.php")))->toBeTrue();
    expect(is_dir(public_path($module)))->toBeTrue();
})->with(['common', 'shop', 'stock', 'recipe']);

it('preserves existing named routes', function () {
    expect(app('router')->has('home'))->toBeTrue();
    expect(app('router')->has('dashboard'))->toBeTrue();
    expect(app('router')->has('invitations.accept'))->toBeTrue();
    expect(app('router')->has('invitations.decline'))->toBeTrue();
});

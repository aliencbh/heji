<?php

use App\common\Services\BackendPages;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

pest()->extend(TestCase::class);

it('discovers new page permissions from backend route middleware', function () {
    Route::get('/permission-discovery', fn (): string => 'ok')
        ->middleware('can:shop.backend.reports.index')
        ->name('shop.backend.reports.index');

    expect(BackendPages::labels())->toHaveKey('reports.index', 'Reports Index');
});

it('excludes all developer pages from the assignable permission catalog', function () {
    $reserved = ['roles', 'database-audit', 'error-logs', 'test-logs', 'database-backups', 'server-status'];
    $labels = BackendPages::labels();
    $pages = BackendPages::pages();

    expect($labels)->toHaveKeys([
        'home',
        'categories.index',
        'categories.create',
        'categories.edit',
        'categories.delete',
        'categories.download',
    ]);

    foreach ($reserved as $page) {
        expect($pages)->not->toHaveKey($page);

        foreach (array_keys($labels) as $permission) {
            expect($permission === $page || str_starts_with($permission, $page.'.'))->toBeFalse();
        }

        foreach (BackendPages::groups() as $permissions) {
            foreach (array_keys($permissions) as $permission) {
                expect($permission === $page || str_starts_with($permission, $page.'.'))->toBeFalse();
            }
        }
    }

    expect($pages['categories']['actions']['categories.delete'])->toBe('删除');
});

it('uses an explicit backend permission when its route name differs', function () {
    Route::get('/permission-discovery-explicit', fn (): string => 'ok')
        ->middleware('can:shop.backend.reports.inspect')
        ->name('shop.backend.reports.read');

    expect(BackendPages::labels())
        ->toHaveKey('reports.inspect', 'Reports Inspect')
        ->not->toHaveKey('reports.read');
    expect(BackendPages::pages()['reports']['actions']['reports.inspect'])->toBe('其他操作');
});

it('never discovers developer gated routes or named routes without an explicit permission', function () {
    Route::get('/permission-discovery-private', fn (): string => 'ok')
        ->middleware('can:shop.developer')
        ->name('shop.backend.private-reports.index');

    Route::get('/permission-discovery-mixed', fn (): string => 'ok')
        ->middleware(['can:stock.backend.private-mixed.index', 'can:stock.developer'])
        ->name('stock.backend.private-mixed.index');

    Route::get('/permission-discovery-reversed', fn (): string => 'ok')
        ->middleware(['can:recipe.developer', 'can:recipe.backend.private-reversed.index'])
        ->name('recipe.backend.private-reversed.index');

    Route::get('/permission-discovery-ungated', fn (): string => 'ok')
        ->name('shop.backend.ungated.index');

    $labels = BackendPages::labels();

    foreach (['private-reports.index', 'private-mixed.index', 'private-reversed.index', 'ungated.index'] as $permission) {
        expect($labels)->not->toHaveKey($permission);
    }
});

it('reserves developer page namespaces even if an explicit backend ability is registered', function () {
    foreach (['roles', 'database-audit', 'error-logs', 'test-logs', 'database-backups', 'server-status'] as $page) {
        Route::get('/permission-discovery-reserved/'.$page, fn (): string => 'ok')
            ->middleware('can:shop.backend.'.$page.'.future-action')
            ->name('shop.backend.'.$page.'.future-action');
    }

    $labels = BackendPages::labels();

    foreach (['roles', 'database-audit', 'error-logs', 'test-logs', 'database-backups', 'server-status'] as $page) {
        expect($labels)->not->toHaveKey($page.'.future-action');
    }
});

it('keeps permission checkboxes visible without depending on generated utility CSS', function () {
    $template = file_get_contents(resource_path('views/common/backend/roles/edit.blade.php'));

    expect($template)
        ->toContain('backend-permission-native')
        ->toContain('all:revert !important');
    expect($template)->not->toContain('data-checkbox-box');
    expect($template)->toContain('appearance:auto !important');
    expect(BackendPages::pages()['categories']['actions']['categories.delete'])->toBe('删除');

    $layoutScript = file_get_contents(public_path('common/js/backend-layout-v8.js'));
    expect($layoutScript)->toContain("element.querySelector('input, select, textarea, button')");

    $styles = file_get_contents(resource_path('css/app.css'));
    expect($styles)->toContain('position: sticky;')->toContain('top: 0;');
});

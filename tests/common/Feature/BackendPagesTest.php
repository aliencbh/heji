<?php

use App\common\Services\BackendPages;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

pest()->extend(TestCase::class);

it('discovers new page permissions from backend route middleware', function () {
    $route = Route::get('/permission-discovery', fn (): string => 'ok')
        ->middleware('can:shop.backend.reports.index')
        ->name('shop.backend.reports.index');

    try {
        expect(BackendPages::labels())->toHaveKey('reports.index', 'Reports Index');
    } finally {
        app('router')->getRoutes()->remove($route);
    }
});

it('discovers named backend actions that use the developer middleware', function () {
    $groups = BackendPages::groups();

    expect(BackendPages::labels())
        ->toHaveKeys([
            'roles.index',
            'roles.create',
            'roles.edit',
            'roles.delete',
            'database-audit.index',
            'database-audit.delete',
            'database-backups.edit',
            'server-status.network-test',
        ])
        ->and($groups[\App\common\Http\Controllers\BackendRoleController::class])
        ->toHaveKey('roles.edit', 'Roles Edit');

    expect(BackendPages::pages())
        ->toHaveKey('roles')
        ->and(BackendPages::pages()['roles']['label'])->toBe('角色与页面权限')
        ->and(BackendPages::pages()['roles']['actions'])
        ->toHaveKeys(['roles.index', 'roles.create', 'roles.edit', 'roles.delete']);

    expect(BackendPages::pages()['database-audit']['actions'])
        ->toHaveKeys(['database-audit.index', 'database-audit.delete'])
        ->and(BackendPages::pages()['database-audit']['actions']['database-audit.index'])->toBe('查看')
        ->and(BackendPages::pages()['database-audit']['actions']['database-audit.delete'])->toBe('删除');
});

it('uses an explicit backend permission when its route name differs', function () {
    $route = Route::get('/permission-discovery-explicit', fn (): string => 'ok')
        ->middleware('can:shop.backend.reports.inspect')
        ->name('shop.backend.reports.read');

    try {
        expect(BackendPages::labels())
            ->toHaveKey('reports.inspect', 'Reports Inspect')
            ->not->toHaveKey('reports.read');
        expect(BackendPages::pages()['reports']['actions']['reports.inspect'])->toBe('其他操作');
    } finally {
        app('router')->getRoutes()->remove($route);
    }
});

it('keeps permission checkboxes visible without depending on generated utility CSS', function () {
    $template = file_get_contents(resource_path('views/common/backend/roles/edit.blade.php'));

    expect($template)
        ->toContain('backend-permission-native')
        ->toContain('all:revert !important');
    expect($template)->not->toContain('data-checkbox-box');
    expect($template)
        ->toContain("'delete' => '删除'")
        ->toContain('appearance:auto !important');

    $layoutScript = file_get_contents(public_path('common/js/backend-layout-v8.js'));
    expect($layoutScript)->toContain("element.querySelector('input, select, textarea, button')");

    $styles = file_get_contents(resource_path('css/app.css'));
    expect($styles)->toContain('position: sticky;')->toContain('top: 0;');
});

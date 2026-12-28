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

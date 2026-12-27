<?php

use App\stock\Http\Middleware\EnsureStockProfile;
use Illuminate\Support\Facades\Route;

Route::domain('stock.laravel.frontend')
    ->name('stock.frontend.')
    ->middleware(EnsureStockProfile::class)
    ->group(function (): void {
        Route::view('/', 'stock::frontend.home')->name('home');
    });

Route::domain('stock.laravel.backend')
    ->name('stock.backend.')
    ->middleware([EnsureStockProfile::class, 'auth', 'verified', 'cache.headers:private;no_store'])
    ->group(function (): void {
        Route::view('/', 'stock::backend.home')->middleware('can:stock.backend.home')->name('home');
        (require __DIR__.'/../common/backend-categories.php')('stock');
        (require __DIR__.'/../common/backend-roles.php')('stock');
        (require __DIR__.'/../common/backend-database-audit.php')('stock');
        (require __DIR__.'/../common/backend-error-logs.php')('stock');
        (require __DIR__.'/../common/backend-test-logs.php')('stock');
        (require __DIR__.'/../common/backend-database-backups.php')('stock');
        (require __DIR__.'/../common/backend-server-status.php')('stock');
    });

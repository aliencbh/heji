<?php

use App\shop\Http\Middleware\EnsureShopProfile;
use Illuminate\Support\Facades\Route;

Route::domain('shop.laravel.frontend')
    ->name('shop.frontend.')
    ->middleware(EnsureShopProfile::class)
    ->group(function (): void {
        Route::view('/', 'shop::frontend.home')->name('home');
    });

Route::domain('shop.laravel.backend')
    ->name('shop.backend.')
    ->middleware([EnsureShopProfile::class, 'auth', 'verified', 'cache.headers:private;no_store'])
    ->group(function (): void {
        Route::view('/', 'shop::backend.home')->middleware('can:shop.backend.home')->name('home');
        (require __DIR__.'/../common/backend-categories.php')('shop');
        (require __DIR__.'/../common/backend-roles.php')('shop');
        (require __DIR__.'/../common/backend-database-audit.php')('shop');
        (require __DIR__.'/../common/backend-error-logs.php')('shop');
        (require __DIR__.'/../common/backend-test-logs.php')('shop');
        (require __DIR__.'/../common/backend-database-backups.php')('shop');
        (require __DIR__.'/../common/backend-server-status.php')('shop');
    });

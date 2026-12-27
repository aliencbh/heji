<?php

use App\recipe\Http\Middleware\EnsureRecipeProfile;
use Illuminate\Support\Facades\Route;

Route::domain('recipe.laravel.backend')
    ->name('recipe.backend.')
    ->middleware([EnsureRecipeProfile::class, 'auth', 'verified', 'cache.headers:private;no_store'])
    ->group(function (): void {
        Route::view('/', 'recipe::backend.home')->middleware('can:recipe.backend.home')->name('home');
        (require __DIR__.'/../common/backend-categories.php')('recipe');
        (require __DIR__.'/../common/backend-roles.php')('recipe');
        (require __DIR__.'/../common/backend-database-audit.php')('recipe');
        (require __DIR__.'/../common/backend-error-logs.php')('recipe');
        (require __DIR__.'/../common/backend-test-logs.php')('recipe');
        (require __DIR__.'/../common/backend-database-backups.php')('recipe');
        (require __DIR__.'/../common/backend-server-status.php')('recipe');
    });

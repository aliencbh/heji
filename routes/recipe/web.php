<?php

use App\recipe\Http\Middleware\EnsureRecipeProfile;
use Illuminate\Support\Facades\Route;

Route::domain('recipe.laravel.backend')
    ->name('recipe.backend.')
    ->middleware([EnsureRecipeProfile::class, 'auth', 'verified', 'can:recipe.admin', 'cache.headers:private;no_store'])
    ->group(function (): void {
        Route::view('/', 'recipe::backend.home')->name('home');
        require __DIR__.'/../common/backend-categories.php';
    });

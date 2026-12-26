<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')
    ->middleware('cache.headers:private;no_store')
    ->name('home');

Route::get('dashboard', DashboardController::class)
    ->middleware(['auth', 'verified', 'cache.headers:private;no_store'])
    ->name('dashboard');

require __DIR__.'/settings.php';
require __DIR__.'/common/web.php';
require __DIR__.'/shop/web.php';
require __DIR__.'/stock/web.php';
require __DIR__.'/recipe/web.php';

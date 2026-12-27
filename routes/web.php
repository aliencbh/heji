<?php

use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')
    ->middleware('cache.headers:private;no_store')
    ->name('home');

require __DIR__.'/settings.php';
require __DIR__.'/common/web.php';
require __DIR__.'/shop/web.php';
require __DIR__.'/stock/web.php';
require __DIR__.'/recipe/web.php';

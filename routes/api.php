<?php

use App\Http\Middleware\SiteContext;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response('ok'))
    ->withoutMiddleware('throttle:api')
    ->middleware(SiteContext::class)
    ->name('health');

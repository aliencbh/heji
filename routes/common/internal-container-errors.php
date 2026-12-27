<?php

use App\common\Http\Controllers\ReceiveContainerErrorLogs;
use Illuminate\Support\Facades\Route;

foreach (['shop', 'stock', 'recipe'] as $module) {
    Route::domain($module.'.laravel.backend')
        ->post('/internal/container-errors', ReceiveContainerErrorLogs::class)
        ->defaults('profile', $module)
        ->name($module.'.internal.container-errors');
}

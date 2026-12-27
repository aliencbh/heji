<?php

use App\common\Http\Controllers\BackendServerStatusController;
use Illuminate\Support\Facades\Route;

return static function (string $module): void {
    Route::prefix('server-status')->name('server-status.')->middleware('can:'.$module.'.developer')->group(function (): void {
        Route::get('/', [BackendServerStatusController::class, 'index'])->name('index');
        Route::get('network-test', [BackendServerStatusController::class, 'networkTest'])
            ->middleware('throttle:10,1')->name('network-test');
    });
};

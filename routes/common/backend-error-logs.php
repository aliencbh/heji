<?php

use App\common\Http\Controllers\BackendErrorLogController;
use Illuminate\Support\Facades\Route;

return static function (string $module): void {
    Route::prefix('error-logs')->name('error-logs.')->middleware('can:'.$module.'.developer')->group(function (): void {
        Route::get('/', [BackendErrorLogController::class, 'index'])->name('index');
        Route::get('create', [BackendErrorLogController::class, 'create'])->name('create');
        Route::post('/', [BackendErrorLogController::class, 'store'])->name('store');

        Route::where(['entry' => '[1-9][0-9]{0,18}'])->group(function (): void {
            Route::get('{entry}', [BackendErrorLogController::class, 'show'])->name('show');
            Route::get('{entry}/delete', [BackendErrorLogController::class, 'confirmDeletion'])->name('confirm-deletion');
            Route::delete('{entry}', [BackendErrorLogController::class, 'destroy'])->middleware('signed:relative')->name('destroy');
        });
    });
};

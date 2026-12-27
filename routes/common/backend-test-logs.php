<?php

use App\common\Http\Controllers\BackendTestLogController;
use Illuminate\Support\Facades\Route;

return static function (string $module): void {
    Route::prefix('test-logs')->name('test-logs.')->middleware('can:'.$module.'.developer')->group(function (): void {
        Route::get('/', [BackendTestLogController::class, 'index'])->name('index');
        Route::get('create', [BackendTestLogController::class, 'create'])->name('create');
        Route::post('/', [BackendTestLogController::class, 'store'])->name('store');

        Route::where(['entry' => '[1-9][0-9]{0,18}'])->group(function (): void {
            Route::get('{entry}', [BackendTestLogController::class, 'show'])->name('show');
            Route::get('{entry}/delete', [BackendTestLogController::class, 'confirmDeletion'])->name('confirm-deletion');
            Route::delete('{entry}', [BackendTestLogController::class, 'destroy'])->middleware('signed:relative')->name('destroy');
        });
    });
};

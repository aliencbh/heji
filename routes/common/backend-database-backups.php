<?php

use App\common\Http\Controllers\DatabaseBackupController;
use Illuminate\Support\Facades\Route;

return static function (string $module): void {
    Route::prefix('database-backups')->name('database-backups.')->middleware('can:'.$module.'.developer')->group(function (): void {
        Route::get('/', [DatabaseBackupController::class, 'index'])->name('index');
        Route::post('/', [DatabaseBackupController::class, 'store'])->name('store');
        Route::post('settings', [DatabaseBackupController::class, 'updateSettings'])->name('settings.update');

        Route::where(['entry' => '[1-9][0-9]{0,18}'])->group(function (): void {
            Route::get('{entry}', [DatabaseBackupController::class, 'show'])->name('show');
            Route::get('{entry}/download', [DatabaseBackupController::class, 'download'])->name('download');
            Route::get('{entry}/delete', [DatabaseBackupController::class, 'confirmDeletion'])->name('confirm-deletion');
            Route::delete('{entry}', [DatabaseBackupController::class, 'destroy'])->middleware('signed:relative')->name('destroy');
        });
    });
};

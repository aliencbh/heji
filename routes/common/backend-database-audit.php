<?php

use App\common\Http\Controllers\DatabaseAuditController;
use Illuminate\Support\Facades\Route;

return static function (string $module): void {
    Route::prefix('database-audit')->name('database-audit.')->middleware('can:'.$module.'.developer')->group(function (): void {
        Route::get('/', [DatabaseAuditController::class, 'index'])->name('index');
        Route::post('delete/confirm', [DatabaseAuditController::class, 'confirmDeletion'])->name('confirm-deletion');
        Route::delete('/', [DatabaseAuditController::class, 'destroy'])->middleware('signed:relative')->name('destroy');

        Route::get('{source}/{entry}', [DatabaseAuditController::class, 'show'])
            ->where(['source' => '[a-z_]{1,64}', 'entry' => '[1-9][0-9]{0,18}'])
            ->name('show');
    });
};

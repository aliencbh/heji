<?php

use App\common\Http\Controllers\BackendRoleController;
use Illuminate\Support\Facades\Route;

return static function (string $module): void {
    Route::prefix('roles')->name('roles.')->middleware('can:'.$module.'.developer')->group(function (): void {
        Route::get('/', [BackendRoleController::class, 'index'])->name('index');
        Route::post('/', [BackendRoleController::class, 'store'])->block()->name('store');

        Route::where(['role' => '(?i:[0-7][0-9a-hjkmnp-tv-z]{25})'])->group(function (): void {
            Route::get('{role}', [BackendRoleController::class, 'edit'])->name('edit');
            Route::patch('{role}', [BackendRoleController::class, 'update'])->block()->name('update');
            Route::post('{role}/membership', [BackendRoleController::class, 'membership'])->block()->name('membership');
            Route::get('{role}/delete', [BackendRoleController::class, 'confirmDeletion'])->name('confirm-deletion');
            Route::delete('{role}', [BackendRoleController::class, 'destroy'])->middleware('signed:relative')->block()->name('destroy');
        });
    });
};

<?php

use App\common\Http\Controllers\BackendRoleAdministratorController;
use App\common\Http\Controllers\BackendRoleController;
use Illuminate\Support\Facades\Route;

return static function (string $module): void {
    Route::prefix('roles')->name('roles.')->group(function () use ($module): void {
        Route::get('/', [BackendRoleController::class, 'index'])
            ->middleware('can:'.$module.'.roles.manage')->name('index');
        Route::post('/', [BackendRoleController::class, 'store'])
            ->middleware('can:'.$module.'.roles.create')->block()->name('store');

        Route::middleware('can:'.$module.'.roles.administrator')
            ->where(['role' => '(?i:[0-7][0-9a-hjkmnp-tv-z]{25})'])
            ->group(function (): void {
                Route::get('{role}/administrator', [BackendRoleAdministratorController::class, 'edit'])->name('administrator.edit');
                Route::patch('{role}/administrator', [BackendRoleAdministratorController::class, 'update'])->block()->name('administrator.update');
            });

        Route::get('{role}', [BackendRoleController::class, 'edit'])
            ->where('role', '(?i:[0-7][0-9a-hjkmnp-tv-z]{25})')
            ->middleware('can:'.$module.'.roles.view,role')->name('edit');

        Route::middleware('can:'.$module.'.roles.delete')
            ->where(['role' => '(?i:[0-7][0-9a-hjkmnp-tv-z]{25})'])
            ->group(function (): void {
                Route::get('{role}/delete', [BackendRoleController::class, 'confirmDeletion'])->name('confirm-deletion');
                Route::delete('{role}', [BackendRoleController::class, 'destroy'])->middleware('signed:relative')->block()->name('destroy');
            });

        Route::patch('{role}', [BackendRoleController::class, 'update'])
            ->where('role', '(?i:[0-7][0-9a-hjkmnp-tv-z]{25})')
            ->middleware('can:'.$module.'.roles.permissions,role')->block()->name('update');

        // Membership mutations remain developer-only during this phase.
        Route::middleware('can:'.$module.'.developer')
            ->where(['role' => '(?i:[0-7][0-9a-hjkmnp-tv-z]{25})'])
            ->group(function (): void {
                Route::post('{role}/membership', [BackendRoleController::class, 'membership'])->block()->name('membership');
            });
    });
};

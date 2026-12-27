<?php

use App\common\Http\Controllers\BackendCategoryController;
use Illuminate\Support\Facades\Route;

return static function (string $module): void {
    $ability = 'can:'.$module.'.backend.categories.';

    Route::prefix('categories')->name('categories.')->group(function () use ($ability): void {
        Route::get('/', [BackendCategoryController::class, 'index'])->middleware($ability.'index')->block()->name('index');
        Route::post('table', [BackendCategoryController::class, 'table'])->middleware($ability.'index')->block()->name('table');
        Route::post('download', [BackendCategoryController::class, 'download'])->middleware($ability.'download')->block()->name('download');
        Route::get('create', [BackendCategoryController::class, 'create'])->middleware($ability.'create')->block()->name('create');
        Route::post('/', [BackendCategoryController::class, 'store'])->middleware($ability.'create')->block()->name('store');

        Route::where(['category' => '[1-9][0-9]{0,18}'])->group(function () use ($ability): void {
            Route::get('{category}/edit', [BackendCategoryController::class, 'edit'])->middleware($ability.'edit')->block()->name('edit');
            Route::patch('{category}', [BackendCategoryController::class, 'update'])->middleware($ability.'edit')->block()->name('update');
            Route::get('{category}/delete', [BackendCategoryController::class, 'confirmDeletion'])->middleware($ability.'delete')->block()->name('confirm-deletion');
            Route::delete('{category}', [BackendCategoryController::class, 'destroy'])
                ->block()
                ->middleware([$ability.'delete', 'signed:relative'])
                ->name('destroy');
        });
    });
};

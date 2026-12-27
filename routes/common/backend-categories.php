<?php

use App\common\Http\Controllers\BackendCategoryController;
use Illuminate\Support\Facades\Route;

Route::prefix('categories')->name('categories.')->group(function (): void {
    Route::get('/', [BackendCategoryController::class, 'index'])->block()->name('index');
    Route::post('table', [BackendCategoryController::class, 'table'])->block()->name('table');
    Route::post('download', [BackendCategoryController::class, 'download'])->block()->name('download');
    Route::get('create', [BackendCategoryController::class, 'create'])->block()->name('create');
    Route::post('/', [BackendCategoryController::class, 'store'])->block()->name('store');

    Route::where(['category' => '[1-9][0-9]{0,18}'])->group(function (): void {
        Route::get('{category}/edit', [BackendCategoryController::class, 'edit'])->block()->name('edit');
        Route::patch('{category}', [BackendCategoryController::class, 'update'])->block()->name('update');
        Route::get('{category}/delete', [BackendCategoryController::class, 'confirmDeletion'])->block()->name('confirm-deletion');
        Route::delete('{category}', [BackendCategoryController::class, 'destroy'])
            ->block()
            ->middleware('signed:relative')
            ->name('destroy');
    });
});

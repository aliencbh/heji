<?php
use App\Http\Controllers\Stock\StockController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/', [StockController::class, 'front']);
	
	Route::post('/adjust', [StockController::class, 'adjust']);
	
	Route::post('/purchase', [StockController::class, 'create']);	
	Route::get('/purchases', [StockController::class, 'purchases']);	
    Route::post('/purchases/{id}/change', [StockController::class, 'change']);
    
    Route::get('/history', [StockController::class, 'history']);
});
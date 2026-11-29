<?php
use App\Http\Controllers\Shop\ShopController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/', [ShopController::class, 'home']);
    Route::post('/cart', [ShopController::class, 'cart']);
    Route::post('/checkout', [ShopController::class, 'checkout']);
    Route::get('/orders/{id}', [ShopController::class, 'detail']);
    Route::get('/orders', [ShopController::class, 'orders']);
    Route::post('/orders/{id}/change', [ShopController::class, 'change']);
});
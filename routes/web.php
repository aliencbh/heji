<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\Recipe\CalendarController;
use App\Http\Controllers\Recipe\DashboardController;
use App\Http\Controllers\Recipe\IngredientController;
use App\Http\Controllers\Recipe\RecipeController;
use App\Http\Controllers\Recipe\ScheduleController;
use App\Http\Controllers\Recipe\ShoppingController;
use App\Http\Controllers\Shop\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Shop\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Shop\CartController;
use App\Http\Controllers\Shop\CheckoutController;
use App\Http\Controllers\Shop\OrderController;
use App\Http\Controllers\Shop\ProductController;
use App\Http\Controllers\Stock\Admin\ItemController as AdminItemController;
use App\Http\Controllers\Stock\AdminController;
use App\Http\Controllers\Stock\ItemController;
use App\Http\Controllers\Stock\PurchaseController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register'])->name('register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');
Route::get('/media/{hash}', [MediaController::class, 'show'])->name('media.show');

Route::domain('shop.laravel.demo')->group(function () {
    Route::middleware('auth')->group(function () {
        Route::get('/products', [ProductController::class, 'index'])->name('shop.products.index');
        Route::post('/cart/add', [CartController::class, 'add'])->name('shop.cart.add');
        Route::get('/cart', [CartController::class, 'show'])->name('shop.cart.show');
        Route::post('/checkout', [CheckoutController::class, 'store'])->name('shop.checkout.store');
        Route::get('/orders', [OrderController::class, 'index'])->name('shop.orders.index');
        Route::post('/orders/{order}/complete', [OrderController::class, 'complete'])->name('shop.orders.complete');
        Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->name('shop.orders.cancel');
    });

    Route::prefix('admin')->middleware(['auth', 'can:access-shop-admin'])->group(function () {
        Route::post('/products', [AdminProductController::class, 'store'])->name('shop.admin.products.store');
        Route::post('/orders/{order}/process', [AdminOrderController::class, 'process'])->name('shop.admin.orders.process');
    });
});

Route::domain('stock.laravel.demo')->group(function () {
    Route::middleware('auth')->group(function () {
        Route::get('/items', [ItemController::class, 'index'])->name('stock.items.index');
        Route::post('/items/{item}/adjust', [ItemController::class, 'adjust'])->name('stock.items.adjust');
        Route::delete('/items/{item}', [ItemController::class, 'destroy'])->name('stock.items.destroy');
        Route::get('/items/{item}/flow', [ItemController::class, 'flow'])->name('stock.items.flow');
        Route::get('/items/export', [ItemController::class, 'export'])->name('stock.items.export');
        Route::post('/items/bulk-action', [ItemController::class, 'bulkAction'])->name('stock.items.bulkAction');
        Route::post('/items/preferences', [ItemController::class, 'preferences'])->name('stock.items.preferences');
        Route::post('/purchases', [PurchaseController::class, 'store'])->name('stock.purchases.store');
        Route::get('/purchases', [PurchaseController::class, 'index'])->name('stock.purchases.index');
        Route::post('/purchases/{purchase}/receive', [PurchaseController::class, 'receive'])->name('stock.purchases.receive');
    });

    Route::prefix('admin')->middleware(['auth', 'can:access-stock-admin'])->group(function () {
        Route::get('/admin', [AdminController::class, 'index'])->name('stock.admin.index');
        Route::post('/admin/items', [AdminItemController::class, 'store'])->name('stock.admin.items.store');
    });
});

Route::domain('recipe.laravel.demo')->group(function () {
    Route::middleware('auth')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('recipe.dashboard.index');
        Route::post('/ingredients', [IngredientController::class, 'store'])->name('recipe.ingredients.store');
        Route::put('/recipes/{recipe}', [RecipeController::class, 'update'])->name('recipe.recipes.update');
        Route::post('/recipes/{recipe}/adjust', [RecipeController::class, 'adjust'])->name('recipe.recipes.adjust');
        Route::post('/recipes/{recipe}/mark-bad', [RecipeController::class, 'markBad'])->name('recipe.recipes.markBad');
        Route::get('/calendar', [CalendarController::class, 'show'])->name('recipe.calendar.show');
        Route::post('/schedule/continuous', [ScheduleController::class, 'continuous'])->name('recipe.schedule.continuous');
        Route::post('/schedule/skip-today', [ScheduleController::class, 'skipToday'])->name('recipe.schedule.skipToday');
        Route::post('/schedule/swap', [ScheduleController::class, 'swap'])->name('recipe.schedule.swap');
        Route::post('/schedule/relayout', [ScheduleController::class, 'relayout'])->name('recipe.schedule.relayout');
        Route::get('/shopping-list', [ShoppingController::class, 'index'])->name('recipe.shopping.index');
    });
});
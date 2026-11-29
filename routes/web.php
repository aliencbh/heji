<?php

use App\Http\Controllers\Common\AccessController;
use App\Http\Controllers\Common\CalendarController;
use App\Http\Controllers\Common\CatalogController;
use App\Http\Controllers\Common\DeveloperController;
use App\Http\Controllers\Common\RoleController;
use App\Http\Controllers\Shop\ShopController;
use App\Http\Controllers\Shop\Admin\OrderController as ShopAdminOrderController;
use App\Http\Controllers\Stock\StockController;
use App\Http\Controllers\Stock\Admin\StockController as StockAdminStockController;
use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AccessController::class, 'form'])->middleware('guest')->name('login');
Route::get('/register', [AccessController::class, 'form'])->middleware('guest')->name('register.form');
Route::post('/register', [AccessController::class, 'register'])->middleware(['guest', 'throttle:access'])->name('register');
Route::post('/login', [AccessController::class, 'login'])->middleware(['guest', 'throttle:access'])->name('login.store');
Route::post('/logout', [AccessController::class, 'logout'])->middleware('auth')->name('logout');

Route::get('/locale/{locale}', function (Request $request, string $locale) {
    abort_unless(in_array($locale, ['zh-Hans', 'en'], true), 404);
    $request->session()->put('locale', $locale);
    return back();
})->name('locale.switch');

Route::get('/media/{hash}', [CatalogController::class, 'photo'])
    ->where('hash', '[a-f0-9]{64}')
    ->name('media.show');

$catalogRoutes = function (string $resource): void {
    Route::prefix('admin')->middleware(['auth', 'catalog.access'])->group(function () use ($resource) {
        Route::get('/'.$resource, [CatalogController::class, 'index'])->defaults('resource', $resource);
        Route::get('/'.$resource.'/new', [CatalogController::class, 'form'])->defaults('resource', $resource);
        Route::get('/'.$resource.'/{id}/edit', [CatalogController::class, 'form'])->whereNumber('id')->defaults('resource', $resource);
        Route::post('/'.$resource, [CatalogController::class, 'save'])->defaults('resource', $resource);
        Route::put('/'.$resource.'/{id}', [CatalogController::class, 'save'])->whereNumber('id')->defaults('resource', $resource);
        Route::delete('/'.$resource.'/{id}', [CatalogController::class, 'delete'])->whereNumber('id')->defaults('resource', $resource);
    });
};

$developerRoutes = function (): void {
    Route::prefix('admin/dev')->middleware(['auth', 'can:developer'])->group(function () {
        Route::get('/audit', [DeveloperController::class, 'audit']);
        Route::delete('/audit', [DeveloperController::class, 'auditDelete']);
        Route::get('/logs/{type}', [DeveloperController::class, 'logs'])->whereIn('type', ['tests', 'errors']);
        Route::post('/logs/{type}', [DeveloperController::class, 'logSave'])->whereIn('type', ['tests', 'errors']);
        Route::post('/logs/{type}/{id}', [DeveloperController::class, 'logSave'])->whereIn('type', ['tests', 'errors'])->whereNumber('id');
        Route::delete('/logs/{type}/{id}', [DeveloperController::class, 'logDelete'])->whereIn('type', ['tests', 'errors'])->whereNumber('id');
        Route::get('/backups', [DeveloperController::class, 'backups']);
        Route::post('/backups', [DeveloperController::class, 'backup']);
        Route::post('/backups/interval', [DeveloperController::class, 'interval']);
        Route::post('/backups/{id}', [DeveloperController::class, 'backupEdit'])->whereNumber('id');
        Route::delete('/backups/{id}', [DeveloperController::class, 'backupDelete'])->whereNumber('id');
        Route::get('/backups/{id}', [DeveloperController::class, 'download'])->whereNumber('id');
        Route::get('/status', [DeveloperController::class, 'status']);
        Route::get('/speed', [DeveloperController::class, 'speed']);
    });
};

$roleRoutes = function (): void {
    Route::prefix('admin')->middleware(['auth', 'can:developer'])->group(function () {
        Route::get('/roles', [RoleController::class, 'index']);
        Route::post('/roles', [RoleController::class, 'create']);
        Route::post('/roles/permissions', [RoleController::class, 'save']);
        Route::delete('/roles/{id}', [RoleController::class, 'delete'])->whereNumber('id');
        Route::post('/roles/assign', [RoleController::class, 'assign']);
    });
};

Route::domain('shop.laravel.demo')->group(function () use ($catalogRoutes, $developerRoutes, $roleRoutes) {
    Route::get('/', [ShopController::class, 'home']);
    Route::post('/cart', [ShopController::class, 'cart']);
    Route::post('/checkout', [ShopController::class, 'checkout'])->middleware('auth');
    Route::get('/orders', [ShopController::class, 'orders'])->middleware(['auth', 'page:orders']);
    Route::get('/orders/{id}', [ShopController::class, 'detail'])->whereNumber('id')->middleware(['auth', 'page:orders']);
    Route::view('/admin', 'dashboard')->middleware('auth');
    Route::get('/admin/orders', [ShopController::class, 'orders'])->middleware(['auth', 'page:orders']);
    Route::post('/admin/orders/{id}', [ShopAdminOrderController::class, 'change'])->whereNumber('id')->middleware(['auth', 'page:orders.update']);
    $catalogRoutes('products');
    $developerRoutes();
    $roleRoutes();
});

Route::domain('stock.laravel.demo')->group(function () use ($catalogRoutes, $developerRoutes, $roleRoutes) {
    Route::get('/', [StockController::class, 'front'])->middleware('auth');
    Route::post('/purchase', [StockController::class, 'create'])->middleware(['auth', 'page:purchase.create']);
    Route::view('/admin', 'dashboard')->middleware('auth');
    Route::get('/admin/purchases', [StockAdminStockController::class, 'purchases'])->middleware(['auth', 'page:purchase.manage']);
    Route::post('/admin/purchases/{id}', [StockAdminStockController::class, 'change'])->whereNumber('id')->middleware(['auth', 'page:purchase.manage.update']);
    Route::view('/admin/adjust', 'adjust')->middleware(['auth', 'page:stock.adjust']);
    Route::post('/admin/adjust', [StockAdminStockController::class, 'adjust'])->middleware(['auth', 'page:stock.adjust']);
    Route::get('/admin/history', [StockAdminStockController::class, 'history'])->middleware(['auth', 'page:stock.history']);
    $catalogRoutes('products');
    $developerRoutes();
    $roleRoutes();
});

Route::domain('recipe.laravel.demo')->group(function () use ($catalogRoutes, $developerRoutes, $roleRoutes) {
    Route::get('/', fn () => redirect('/admin/calendar'));
    Route::get('/admin', [CalendarController::class, 'index'])->middleware(['auth', 'page:calendar']);
    Route::get('/admin/calendar', [CalendarController::class, 'index'])->middleware(['auth', 'page:calendar']);
    Route::post('/admin/calendar/generate', [CalendarController::class, 'generate'])->middleware(['auth', 'page:calendar.edit']);
    Route::post('/admin/calendar/skip', [CalendarController::class, 'skip'])->middleware(['auth', 'page:calendar.edit']);
    Route::post('/admin/calendar/swap', [CalendarController::class, 'swap'])->middleware(['auth', 'page:calendar.edit']);
    Route::post('/admin/calendar/settings', [CalendarController::class, 'settings'])->middleware(['auth', 'page:calendar.settings']);
    Route::get('/admin/restock', [CalendarController::class, 'restock'])->middleware(['auth', 'page:restock']);
    Route::post('/admin/restock', [CalendarController::class, 'remaining'])->middleware(['auth', 'page:restock.update']);
    $catalogRoutes('ingredients');
    $catalogRoutes('recipes');
    Route::get('/admin/dish/{id}', [CatalogController::class, 'recipe'])->whereNumber('id')->middleware(['auth', 'page:recipes']);
    Route::patch('/admin/dish/{id}/adjustment', [CatalogController::class, 'adjustment'])->whereNumber('id')->middleware(['auth', 'page:recipes.edit']);
    Route::post('/admin/dish/{id}', [CatalogController::class, 'flags'])->whereNumber('id')->middleware(['auth', 'page:recipes.edit']);
    $developerRoutes();
    $roleRoutes();
});

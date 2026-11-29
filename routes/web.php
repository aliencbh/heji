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
use Illuminate\Support\Facades\Route;

Route::get('/login', [AccessController::class, 'form']);
Route::get('/register', [AccessController::class, 'form']);
Route::post('/register', [AccessController::class, 'register']);
Route::post('/login', [AccessController::class, 'login'])->middleware('throttle:login');
Route::post('/logout', [AccessController::class, 'logout']);

Route::domain('shop.laravel.demo')->group(function () {
    Route::middleware('auth')->group(function () {
        Route::get('/', [ShopController::class, 'home']);
        Route::post('/cart', [ShopController::class, 'cart']);
        Route::post('/checkout', [ShopController::class, 'checkout']);
        Route::get('/orders/{id}', [ShopController::class, 'detail']);
        Route::get('/orders', [ShopController::class, 'orders']);
    });
    
    Route::prefix('admin')->middleware(['auth', 'can:access-shop-admin'])->group(function () {
        Route::get('/orders', [ShopController::class, 'orders']);
        Route::post('/orders/{id}/change', [ShopAdminOrderController::class, 'change']);
        Route::get('/products', [CatalogController::class, 'index'])->defaults('resource', 'products');
        Route::get('/products/new', [CatalogController::class, 'form'])->defaults('resource', 'products');
        Route::get('/products/{id}', [CatalogController::class, 'form'])->defaults('resource', 'products');
        Route::post('/products', [CatalogController::class, 'save'])->defaults('resource', 'products');
        Route::put('/products/{id}', [CatalogController::class, 'save'])->defaults('resource', 'products');
        Route::delete('/products/{id}', [CatalogController::class, 'delete'])->defaults('resource', 'products');
        Route::get('/media/{hash}', [CatalogController::class, 'photo']);
        Route::get('/roles', [RoleController::class, 'index']);
        Route::post('/roles/save', [RoleController::class, 'save']);
        Route::post('/roles/create', [RoleController::class, 'create']);
        Route::delete('/roles/{id}', [RoleController::class, 'delete']);
        Route::post('/roles/assign', [RoleController::class, 'assign']);
    });
});

Route::domain('stock.laravel.demo')->group(function () {
    Route::middleware('auth')->group(function () {
        Route::get('/', [StockController::class, 'front']);
        Route::post('/purchases', [StockController::class, 'create']);
    });
    
    Route::prefix('admin')->middleware(['auth', 'can:access-stock-admin'])->group(function () {
        Route::get('/purchases', [StockAdminStockController::class, 'purchases']);
        Route::post('/purchases/{id}/change', [StockAdminStockController::class, 'change']);
        Route::post('/adjust', [StockAdminStockController::class, 'adjust']);
        Route::get('/history', [StockAdminStockController::class, 'history']);
        Route::get('/ingredients', [CatalogController::class, 'index'])->defaults('resource', 'ingredients');
        Route::get('/ingredients/new', [CatalogController::class, 'form'])->defaults('resource', 'ingredients');
        Route::get('/ingredients/{id}', [CatalogController::class, 'form'])->defaults('resource', 'ingredients');
        Route::post('/ingredients', [CatalogController::class, 'save'])->defaults('resource', 'ingredients');
        Route::put('/ingredients/{id}', [CatalogController::class, 'save'])->defaults('resource', 'ingredients');
        Route::delete('/ingredients/{id}', [CatalogController::class, 'delete'])->defaults('resource', 'ingredients');
        Route::get('/roles', [RoleController::class, 'index']);
        Route::post('/roles/save', [RoleController::class, 'save']);
        Route::post('/roles/create', [RoleController::class, 'create']);
        Route::delete('/roles/{id}', [RoleController::class, 'delete']);
        Route::post('/roles/assign', [RoleController::class, 'assign']);
    });
});

Route::domain('recipe.laravel.demo')->group(function () {
    Route::middleware('auth')->group(function () {
        Route::get('/shopping-list', [CalendarController::class, 'restock']);
        Route::post('/remaining', [CalendarController::class, 'remaining']);
    });
    
    Route::prefix('admin')->middleware(['auth', 'can:access-recipe-admin'])->group(function () {
        Route::get('/', [CalendarController::class, 'index']);
        Route::get('/calendar', [CalendarController::class, 'index']);
        Route::post('/calendar/generate', [CalendarController::class, 'generate']);
        Route::post('/calendar/skip', [CalendarController::class, 'skip']);
        Route::post('/calendar/swap', [CalendarController::class, 'swap']);
        Route::post('/calendar/settings', [CalendarController::class, 'settings']);
        Route::get('/recipes', [CatalogController::class, 'index'])->defaults('resource', 'recipes');
        Route::get('/recipes/new', [CatalogController::class, 'form'])->defaults('resource', 'recipes');
        Route::get('/recipes/{id}', [CatalogController::class, 'form'])->defaults('resource', 'recipes');
        Route::post('/recipes', [CatalogController::class, 'save'])->defaults('resource', 'recipes');
        Route::put('/recipes/{id}', [CatalogController::class, 'save'])->defaults('resource', 'recipes');
        Route::delete('/recipes/{id}', [CatalogController::class, 'delete'])->defaults('resource', 'recipes');
        Route::get('/dish/{id}', [CatalogController::class, 'recipe']);
        Route::post('/dish/{id}/adjustment', [CatalogController::class, 'adjustment']);
        Route::post('/dish/{id}/flags', [CatalogController::class, 'flags']);
        Route::get('/roles', [RoleController::class, 'index']);
        Route::post('/roles/save', [RoleController::class, 'save']);
        Route::post('/roles/create', [RoleController::class, 'create']);
        Route::delete('/roles/{id}', [RoleController::class, 'delete']);
        Route::post('/roles/assign', [RoleController::class, 'assign']);
        Route::get('/developer/audit', [DeveloperController::class, 'audit']);
        Route::delete('/developer/audit', [DeveloperController::class, 'auditDelete']);
        Route::get('/developer/logs/{type}', [DeveloperController::class, 'logs']);
        Route::post('/developer/logs/{type}', [DeveloperController::class, 'logSave']);
        Route::delete('/developer/logs/{type}/{id}', [DeveloperController::class, 'logDelete']);
        Route::get('/developer/backups', [DeveloperController::class, 'backups']);
        Route::post('/developer/backups', [DeveloperController::class, 'backup']);
        Route::post('/developer/backups/interval', [DeveloperController::class, 'interval']);
        Route::post('/developer/backups/{id}', [DeveloperController::class, 'backupEdit']);
        Route::delete('/developer/backups/{id}', [DeveloperController::class, 'backupDelete']);
        Route::get('/developer/backups/{id}/download', [DeveloperController::class, 'download']);
        Route::get('/developer/status', [DeveloperController::class, 'status']);
        Route::get('/developer/speed', [DeveloperController::class, 'speed']);
    });
});
<?php
use App\Http\Controllers\Recipe\Admin\RecipeController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->middleware(['auth'])->group(function () {
    Route::get('/', [RecipeController::class, 'calendar']);
    Route::get('/calendar', [RecipeController::class, 'calendar']);
    Route::post('/calendar/generate', [RecipeController::class, 'generate']);
    Route::post('/calendar/skip', [RecipeController::class, 'skip']);
    Route::post('/calendar/swap', [RecipeController::class, 'swap']);
    Route::post('/calendar/settings', [RecipeController::class, 'settings']);

    Route::get('/dish/{id}', [RecipeController::class, 'recipe']);
    Route::post('/dish/{id}/adjustment', [RecipeController::class, 'adjustment']);
    Route::post('/dish/{id}/flags', [RecipeController::class, 'flags']);
	
    Route::get('/ingredients', [RecipeController::class, 'index'])->defaults('resource', 'ingredients');
    Route::get('/ingredients/new', [RecipeController::class, 'form'])->defaults('resource', 'ingredients');
    Route::get('/ingredients/{id}', [RecipeController::class, 'form'])->defaults('resource', 'ingredients');
    Route::post('/ingredients', [RecipeController::class, 'save'])->defaults('resource', 'ingredients');
    Route::put('/ingredients/{id}', [RecipeController::class, 'save'])->defaults('resource', 'ingredients');
    Route::delete('/ingredients/{id}', [RecipeController::class, 'delete'])->defaults('resource', 'ingredients');
	
    Route::get('/products', [RecipeController::class, 'index'])->defaults('resource', 'products');
    Route::get('/products/new', [RecipeController::class, 'form'])->defaults('resource', 'products');
    Route::get('/products/{id}', [RecipeController::class, 'form'])->defaults('resource', 'products');
    Route::post('/products', [RecipeController::class, 'save'])->defaults('resource', 'products');
    Route::put('/products/{id}', [RecipeController::class, 'save'])->defaults('resource', 'products');
    Route::delete('/products/{id}', [RecipeController::class, 'delete'])->defaults('resource', 'products');
	
    Route::get('/recipes', [RecipeController::class, 'index'])->defaults('resource', 'recipes');
    Route::get('/recipes/new', [RecipeController::class, 'form']);
    Route::get('/recipes/{id}', [RecipeController::class, 'form']);
    Route::post('/recipes', [RecipeController::class, 'save'])->defaults('resource', 'recipes');
    Route::put('/recipes/{id}', [RecipeController::class, 'save'])->defaults('resource', 'recipes');
    Route::delete('/recipes/{id}', [RecipeController::class, 'delete'])->defaults('resource', 'recipes');
	
	Route::post('/remaining', [RecipeController::class, 'remaining']);
	
	Route::get('/shopping-list', [RecipeController::class, 'restock']);    
});
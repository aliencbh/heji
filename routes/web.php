<?php
use App\Http\Controllers\Common\AccessController;
use App\Http\Controllers\Common\DeveloperController;
use App\Http\Controllers\Common\MediaController;
use App\Http\Controllers\Common\RoleController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AccessController::class, 'form']);
Route::get('/register', [AccessController::class, 'form']);
Route::post('/register', [AccessController::class, 'register']);
Route::post('/login', [AccessController::class, 'login'])->middleware('throttle:login');
Route::post('/logout', [AccessController::class, 'logout']);

Route::get('/media/{hash}', [MediaController::class, 'show']);

Route::prefix('admin')->middleware(['auth'])->group(function () {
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
	
	Route::get('/roles', [RoleController::class, 'index']);
    Route::post('/roles/save', [RoleController::class, 'save']);
    Route::post('/roles/create', [RoleController::class, 'create']);
    Route::delete('/roles/{id}', [RoleController::class, 'delete']);
    Route::post('/roles/assign', [RoleController::class, 'assign']);
});
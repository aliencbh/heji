<?php

use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\ProfileBiometricVerificationController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'cache.headers:private;no_store'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('settings/profile/biometric/{factor}/options', [ProfileBiometricVerificationController::class, 'options'])
        ->whereIn('factor', ['fingerprint', 'face'])
        ->middleware('throttle:10,1')
        ->name('profile.biometric.options');

    Route::post('settings/profile/biometric/{factor}', [ProfileBiometricVerificationController::class, 'verify'])
        ->whereIn('factor', ['fingerprint', 'face'])
        ->middleware('throttle:10,1')
        ->name('profile.biometric.verify');
});

Route::middleware(['auth', 'verified', 'cache.headers:private;no_store'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');

});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');

<?php

use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('new-password', [SecurityController::class, 'first'])->name('new-password');
    Route::post('new-password', [SecurityController::class, 'storeFirst'])->middleware('throttle:10,1')->name('new-password.store');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::get('two-factor', [SecurityController::class, 'twoFactor'])->middleware(RequirePassword::class);
    Route::delete('settings/sessions/{session?}', [SecurityController::class, 'endSession'])->middleware(RequirePassword::class);

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');
});

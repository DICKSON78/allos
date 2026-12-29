<?php

use App\Http\Controllers\Applicant\AccountController;
use App\Http\Controllers\Applicant\ApplicationController;
use App\Http\Controllers\Applicant\AuthController;
use App\Http\Controllers\Applicant\PortalController;
use Illuminate\Support\Facades\Route;

// People who apply for a job. They sign in here and nowhere else.
Route::prefix('applicant')->name('applicant.')->group(function () {
    Route::controller(AuthController::class)->group(function () {
        Route::get('login', 'login')->name('login');
        Route::post('login', 'signIn')->middleware('throttle:applicant-login');
        Route::get('register', 'register')->name('register');
        Route::post('register', 'signUp')->middleware('throttle:applicant-register');
        Route::get('forgot-password', 'forgot');
        Route::post('forgot-password', 'sendLink')->middleware('throttle:applicant-mail');
        Route::get('reset-password/{token}', 'choose');
        Route::post('reset-password', 'reset')->middleware('throttle:applicant-mail');
    });
    // From a link in the email, without signing in. The button on that page does it, so a mail scanner cannot.
    Route::controller(AccountController::class)->middleware('signed')->prefix('alerts/{applicant}/stop')->group(function () {
        Route::get('/', 'askStop')->name('stop');
        Route::post('/', 'stop');
    });

    Route::middleware('applicant')->group(function () {
        Route::post('logout', [AuthController::class, 'signOut']);
        Route::get('verify/{applicant}/{hash}', [AuthController::class, 'verify'])->middleware('signed')->name('verify');
        Route::post('verify', [AuthController::class, 'resend'])->middleware('throttle:applicant-mail');
        Route::controller(PortalController::class)->group(function () {
            Route::get('/', 'index')->name('home');
            Route::get('profile', 'profile');
            Route::put('profile', 'update')->middleware('throttle:applicant-write');
            Route::post('cv', 'storeCv')->middleware('throttle:applicant-write');
            Route::delete('cv', 'destroyCv');
            Route::get('files/{file}', 'file');
        });
        Route::controller(ApplicationController::class)->prefix('applications/{application}')->whereNumber('application')->group(function () {
            Route::get('/', 'show');
            Route::post('messages', 'write')->middleware('throttle:applicant-write');
            Route::post('interviews/{interview}', 'answer')->middleware('throttle:applicant-write');
            Route::post('withdraw', 'withdraw');
        });
        Route::controller(AccountController::class)->group(function () {
            Route::get('settings', 'edit');
            Route::put('settings/alerts', 'alerts');
            Route::put('settings/email', 'email')->middleware('throttle:applicant-login');
            Route::put('settings/password', 'password')->middleware('throttle:applicant-write');
            Route::get('export', 'export')->middleware('throttle:10,1');
            Route::delete('account', 'destroy')->middleware('throttle:applicant-write');
        });
    });
});

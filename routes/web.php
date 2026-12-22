<?php

use App\Http\Controllers\InvitationController;
use App\Http\Controllers\Site\SiteController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'site/home')->name('home');

foreach (SiteController::PAGES as $page) {
    Route::inertia($page, "site/{$page}")->name($page);
}

Route::post('contact', [SiteController::class, 'contact'])->middleware('throttle:contact')->name('contact.store');
Route::get('insights', [SiteController::class, 'insights'])->name('insights');
Route::get('insights/{slug}', [SiteController::class, 'insight'])->name('insights.show');
Route::get('sitemap.xml', [SiteController::class, 'sitemap'])->name('sitemap');

Route::middleware('guest')->group(function () {
    Route::get('invitation/{token}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('invitation/{token}', [InvitationController::class, 'accept'])->middleware('throttle:10,1')->name('invitation.accept');
});

require __DIR__.'/settings.php';

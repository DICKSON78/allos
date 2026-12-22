<?php

use App\Http\Controllers\InvitationController;
use App\Http\Controllers\Site\OfferController;
use App\Http\Controllers\Site\QuotationController;
use App\Http\Controllers\Site\SiteController;
use Illuminate\Support\Facades\Route;

foreach (array_keys(SiteController::PAGES) as $page) {
    Route::get($page === 'home' ? '/' : $page, [SiteController::class, 'page'])->name($page);
}

Route::post('contact', [SiteController::class, 'contact'])->middleware('throttle:contact')->name('contact.store');
Route::get('insights', [SiteController::class, 'insights'])->name('insights');
Route::get('insights/{slug}', [SiteController::class, 'insight'])->name('insights.show');
Route::get('projects', [SiteController::class, 'projects'])->name('projects');
Route::get('projects/{slug}', [SiteController::class, 'project'])->name('projects.show');
Route::get('careers', [SiteController::class, 'careers'])->name('careers');
Route::get('careers/{slug}', [SiteController::class, 'vacancy'])->name('careers.show');
Route::post('careers/{slug}', [SiteController::class, 'apply'])->middleware('throttle:apply')->name('careers.apply');
Route::get('sitemap.xml', [SiteController::class, 'sitemap'])->name('sitemap');

// The client reads and answers a quotation with a secret link from the office.
Route::controller(QuotationController::class)->prefix('quotation/{token}')->middleware('throttle:60,1')->group(function () {
    Route::get('/', 'show');
    Route::get('pdf', 'pdf');
    Route::post('accept', 'accept')->middleware('throttle:10,1');
    Route::post('decline', 'decline')->middleware('throttle:10,1');
});

// The candidate answers a job offer in the same way.
Route::controller(OfferController::class)->prefix('offer/{token}')->middleware('throttle:60,1')->group(function () {
    Route::get('/', 'show');
    Route::get('pdf', 'pdf');
    Route::post('accept', 'accept')->middleware('throttle:10,1');
    Route::post('decline', 'decline')->middleware('throttle:10,1');
});

Route::middleware('guest')->group(function () {
    Route::get('invitation/{token}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('invitation/{token}', [InvitationController::class, 'accept'])->middleware('throttle:10,1')->name('invitation.accept');
});

require __DIR__.'/settings.php';

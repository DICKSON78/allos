<?php

use App\Http\Controllers\Applicant\ApplicationController;
use App\Http\Controllers\Site\ContractController;
use App\Http\Controllers\Site\MailingController;
use App\Http\Controllers\Site\OfferController;
use App\Http\Controllers\Site\QuotationController;
use App\Http\Controllers\Site\SiteController;
use App\Http\Controllers\Site\SupportController;
use App\Http\Controllers\Site\VerifyController;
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
Route::post('careers/{slug}', [ApplicationController::class, 'store'])->middleware(['applicant', 'throttle:apply'])->name('careers.apply');
Route::get('sitemap.xml', [SiteController::class, 'sitemap'])->name('sitemap');

// The client reads and answers a quotation with a secret link from the office.
Route::controller(QuotationController::class)->prefix('quotation/{token}')->middleware('throttle:60,1')->group(function () {
    Route::get('/', 'show');
    Route::get('pdf', 'pdf');
    Route::post('accept', 'accept')->middleware('throttle:10,1,write');
    Route::post('decline', 'decline')->middleware('throttle:10,1,write');
});

// The candidate answers a job offer in the same way.
Route::controller(OfferController::class)->prefix('offer/{token}')->middleware('throttle:60,1')->group(function () {
    Route::get('/', 'show');
    Route::get('pdf', 'pdf');
    Route::post('accept', 'accept')->middleware('throttle:10,1,write');
    Route::post('decline', 'decline')->middleware('throttle:10,1,write');
});

// The client reads and signs a contract.
Route::controller(ContractController::class)->prefix('contract/{token}')->middleware('throttle:60,1')->group(function () {
    Route::get('/', 'show');
    Route::get('pdf', 'pdf');
    Route::post('accept', 'accept')->middleware('throttle:10,1,write');
    Route::post('decline', 'decline')->middleware('throttle:10,1,write');
});

// Help for clients: the form, and one request with everything that was written about it.
Route::controller(SupportController::class)->group(function () {
    Route::get('support', 'form')->name('support');
    Route::post('support', 'store')->middleware('throttle:support');
    Route::prefix('ticket/{token}')->middleware('throttle:120,1')->group(function () {
        Route::get('/', 'show');
        Route::get('files/{file}', 'file')->whereNumber('file');
        Route::post('messages', 'reply')->middleware('throttle:10,1,write');
        Route::post('solved', 'solved')->middleware('throttle:10,1,write');
        Route::post('rating', 'rate')->middleware('throttle:10,1,write');
    });
});

// The links in mailings: to stop them, and to the page that was asked for.
Route::controller(MailingController::class)->middleware('throttle:60,1,mailing')->group(function () {
    Route::get('unsubscribe/{token}', 'show');
    Route::post('unsubscribe/{token}', 'out');
    Route::post('subscribe-again/{token}', 'again');
    Route::get('c/{token}/{link}', 'open')->whereNumber('link');
});

Route::get('verify/{code}', VerifyController::class)->middleware('throttle:60,1');

require __DIR__.'/applicant.php';
require __DIR__.'/settings.php';

// Gives pages that do not exist the look of the website.
Route::any('{path}', fn () => abort(404))->where('path', '.*')->fallback();

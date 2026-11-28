<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Frontend\RootController;
use App\Http\Controllers\Frontend\PaymentController;
use App\Http\Controllers\Frontend\SwichPayinController;
use App\Http\Controllers\Frontend\ManifestController;
use App\Http\Controllers\Frontend\SitemapController;
use App\Http\Controllers\Frontend\MetaCatalogFeedController;
use App\Http\Controllers\Installer\InstallerController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::prefix('install')->name('installer.')->middleware(['web'])->group(function () {
    Route::get('/', [InstallerController::class, 'index'])->name('index');
    Route::get('/requirement', [InstallerController::class, 'requirement'])->name('requirement');
    Route::get('/permission', [InstallerController::class, 'permission'])->name('permission');
    Route::get('/license', [InstallerController::class, 'license'])->name('license');
    Route::post('/license', [InstallerController::class, 'licenseStore'])->name('licenseStore');
    Route::get('/site', [InstallerController::class, 'site'])->name('site');
    Route::post('/site', [InstallerController::class, 'siteStore'])->name('siteStore');
    Route::get('/database', [InstallerController::class, 'database'])->name('database');
    Route::post('/database', [InstallerController::class, 'databaseStore'])->name('databaseStore');
    Route::get('/final', [InstallerController::class, 'final'])->name('final');
    Route::get('/final-store', [InstallerController::class, 'finalStore'])->name('finalStore');
});

Route::get('/', [RootController::class, 'index'])->middleware(['installed'])->name('home');
Route::match(['get', 'post'], '/payin/callback', [SwichPayinController::class, 'callback'])->middleware(['installed'])->name('payin.callback');
Route::prefix('payment')->name('payment.')->middleware(['installed'])->group(function () {
    Route::match(['get', 'post'], '/swich/callback', [SwichPayinController::class, 'callback'])->name('swich.callback');
    Route::get('/swich/{order}/waiting', [SwichPayinController::class, 'waiting'])->name('swich.waiting');
    Route::post('/swich/{order}/initiate', [SwichPayinController::class, 'initiate'])->name('swich.initiate');
    Route::get('/swich/{order}/status', [SwichPayinController::class, 'status'])->name('swich.status');
    Route::get('/swich/{paymentGateway}/{order}/waiting', [SwichPayinController::class, 'waiting']);
    Route::get('/swich/{paymentGateway}/{order}/status', [SwichPayinController::class, 'status']);
    Route::get('/{paymentGateway:slug}/pay/{order}', [PaymentController::class, 'index'])->name('index');
    Route::post('/{order}/pay', [PaymentController::class, 'payment'])->name('store');
    Route::match(['get', 'post'], '/{paymentGateway:slug}/{order}/success', [PaymentController::class, 'success'])->name('success');
    Route::match(['get', 'post'], '/{paymentGateway:slug}/{order}/fail', [PaymentController::class, 'fail'])->name('fail');
    Route::match(['get', 'post'], '/{paymentGateway:slug}/{order}/cancel', [PaymentController::class, 'cancel'])->name('cancel');
    Route::get('/successful/{order}', [PaymentController::class, 'successful'])->name('successful');
});

// Prefer public/manifest.json (static). This route is a fallback when the file is missing.
Route::get('/manifest.json', [ManifestController::class, 'show'])
    ->middleware(['installed'])
    ->withoutMiddleware([
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
        \App\Http\Middleware\ActiveUserTracker::class,
    ])
    ->name('laravelpwa.manifest');
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->middleware(['installed'])->name('sitemap');
Route::get('/feeds/meta-catalog.csv', [MetaCatalogFeedController::class, 'csv'])
    ->middleware(['installed'])
    ->name('feeds.metaCatalog');
Route::get('/{any}', [RootController::class, 'index'])->middleware(['installed'])->where(['any' => '.*']);

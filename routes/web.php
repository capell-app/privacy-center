<?php

declare(strict_types=1);

use Capell\PrivacyCenter\Http\Controllers\DownloadPrivacyExportController;
use Capell\PrivacyCenter\Http\Controllers\PrivacyRequestIntakeController;
use Capell\PrivacyCenter\Http\Controllers\PrivacyRequestVerificationController;
use Capell\PrivacyCenter\Http\Controllers\ShowConsentPreferencesController;
use Capell\PrivacyCenter\Http\Controllers\ShowConsentRuntimeScriptController;
use Capell\PrivacyCenter\Http\Controllers\StoreConsentPreferencesController;
use Capell\PrivacyCenter\Http\Middleware\SpeakSiteLanguage;
use Illuminate\Support\Facades\Route;

Route::prefix('privacy/consent')
    ->name('capell-privacy-center.consent.')
    ->middleware([SpeakSiteLanguage::class, 'web'])
    ->group(function (): void {
        Route::get('/', ShowConsentPreferencesController::class)->name('show');
        Route::post('/', StoreConsentPreferencesController::class)
            ->middleware('throttle:capell-privacy-center-consent')
            ->name('store');
    });

// Each handler answers 404 unless the installation and the resolved site turn the form on.
Route::prefix('privacy/requests')
    ->name('capell-privacy-center.requests.')
    ->middleware([SpeakSiteLanguage::class, 'web'])
    ->group(function (): void {
        Route::get('/', [PrivacyRequestIntakeController::class, 'show'])->name('show');
        Route::post('/', [PrivacyRequestIntakeController::class, 'store'])
            ->middleware('throttle:capell-privacy-center-request-intake')
            ->name('store');
        // The signature proves the link came from us; the handler checks the single-use token and
        // its expiry, so an expired or used link gets an explanation rather than a bare error.
        Route::get('verify/{reference}/{token}', [PrivacyRequestVerificationController::class, 'show'])
            ->middleware(['signed', 'throttle:capell-privacy-center-request-verify'])
            ->where(['reference' => 'PR-[0-9A-Z]{26}', 'token' => '[0-9A-Za-z]{64}'])
            ->name('verify');
        Route::post('verify/{reference}/{token}', [PrivacyRequestVerificationController::class, 'confirm'])
            ->middleware(['signed', 'throttle:capell-privacy-center-request-verify'])
            ->where(['reference' => 'PR-[0-9A-Z]{26}', 'token' => '[0-9A-Za-z]{64}'])
            ->name('confirm');
    });

// The signed link is the only credential: it expires, allows a few downloads and is logged. The link shows a button and
// the button, sent to the same signed address, downloads.
Route::get('privacy/exports/{token}', [DownloadPrivacyExportController::class, 'show'])
    ->middleware([SpeakSiteLanguage::class, 'web', 'signed', 'throttle:capell-privacy-center-export-download'])
    ->where('token', '[0-9a-z]{26}')
    ->name('capell-privacy-center.exports.download');
Route::post('privacy/exports/{token}', [DownloadPrivacyExportController::class, 'download'])
    ->middleware([SpeakSiteLanguage::class, 'web', 'signed', 'throttle:capell-privacy-center-export-download'])
    ->where('token', '[0-9a-z]{26}')
    ->name('capell-privacy-center.exports.confirm');

// No session or cookies, so a CDN or browser can cache it; the URL carries the script's content hash.
Route::get('privacy/consent-runtime.js', ShowConsentRuntimeScriptController::class)
    ->middleware('throttle:capell-privacy-center-runtime-script')
    ->name('capell-privacy-center.consent.runtime-script');

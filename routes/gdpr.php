<?php

use BlazingSun\Gdpr\Http\Controllers\Admin\BreachController;
use BlazingSun\Gdpr\Http\Controllers\Admin\ConsentLogController;
use BlazingSun\Gdpr\Http\Controllers\Admin\DashboardController;
use BlazingSun\Gdpr\Http\Controllers\Admin\PolicyController;
use BlazingSun\Gdpr\Http\Controllers\Admin\ProcessingController;
use BlazingSun\Gdpr\Http\Controllers\Admin\RequestController;
use BlazingSun\Gdpr\Http\Controllers\Admin\SettingsController;
use BlazingSun\Gdpr\Http\Controllers\ConsentController;
use BlazingSun\Gdpr\Http\Controllers\GuestRequestController;
use BlazingSun\Gdpr\Http\Controllers\PrivacyController;
use BlazingSun\Gdpr\Models\Policy;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

$routes = config('gdpr.routes');

// Public consent endpoint: pages may be cached, so no CSRF token; throttled and size-limited instead (§3.4).
Route::post($routes['consent_path'], ConsentController::class)
    ->middleware(['web', 'throttle:gdpr-consent'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('gdpr.consent');

// Public page for a policy stored as text (when no external URL was given).
Route::middleware($routes['guest_middleware'])->get(($routes['policy_prefix'] ?? 'legal').'/{document}', [GuestRequestController::class, 'policy'])
    ->whereIn('document', Policy::DOCUMENTS)->name('gdpr.policy.show');

Route::middleware($routes['user_middleware'])->prefix($routes['user_prefix'])->name('gdpr.privacy.')->group(function () {
    Route::get('/', [PrivacyController::class, 'index'])->name('index');
    Route::put('/profile', [PrivacyController::class, 'updateProfile'])->name('profile');
    Route::get('/export', [PrivacyController::class, 'export'])->middleware('throttle:6,1')->name('export');
    Route::post('/requests', [PrivacyController::class, 'storeRequest'])->middleware('throttle:gdpr-guest-request')->name('requests.store');
    Route::post('/reconsent', [PrivacyController::class, 'reconsent'])->name('reconsent');
    Route::delete('/account', [PrivacyController::class, 'destroy'])->middleware('throttle:gdpr-delete-account')->name('destroy');
});

Route::middleware($routes['guest_middleware'])->prefix($routes['guest_prefix'])->name('gdpr.request.')->group(function () {
    Route::get('/', [GuestRequestController::class, 'create'])->name('create');
    Route::post('/', [GuestRequestController::class, 'store'])->middleware('throttle:gdpr-guest-request')->name('store');
    Route::get('/verify/{token}', [GuestRequestController::class, 'verify'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:10,1')->name('verify');
});

Route::middleware($routes['admin_middleware'])->prefix($routes['admin_prefix'])->name('gdpr.admin.')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('/requests', [RequestController::class, 'index'])->name('requests.index');
    Route::get('/requests/{dataRequest}', [RequestController::class, 'show'])->name('requests.show');
    Route::get('/requests/{dataRequest}/export', [RequestController::class, 'export'])->name('requests.export');
    Route::post('/requests/{dataRequest}/{action}', [RequestController::class, 'action'])
        ->whereIn('action', ['start', 'note', 'extend', 'complete', 'reject', 'erase'])->name('requests.action');

    Route::get('/consents', [ConsentLogController::class, 'index'])->name('consents.index');
    Route::get('/consents/export', [ConsentLogController::class, 'export'])->name('consents.export');
    Route::get('/consents/{consent}', [ConsentLogController::class, 'show'])->name('consents.show');

    Route::get('/settings/{section}', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::put('/settings/{section}', [SettingsController::class, 'update'])->name('settings.update');
    Route::post('/retention/run', [SettingsController::class, 'runRetention'])->name('retention.run');

    Route::get('/policies', [PolicyController::class, 'index'])->name('policies.index');
    Route::post('/policies', [PolicyController::class, 'store'])->name('policies.store');

    Route::get('/processing/export', [ProcessingController::class, 'export'])->name('processing.export');
    Route::resource('processing', ProcessingController::class)->except('show')->parameters(['processing' => 'activity']);

    Route::post('/breaches/{breach}/notify', [BreachController::class, 'notify'])->name('breaches.notify');
    Route::resource('breaches', BreachController::class)->except('show');
});

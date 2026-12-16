<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;
use Webkul\PayTR\Http\Controllers\PaymentController;

$csrfMiddleware = array_values(array_filter([
    VerifyCsrfToken::class,
    ValidateCsrfToken::class,
    PreventRequestForgery::class,
], 'class_exists'));

Route::group(['middleware' => ['web']], function () use ($csrfMiddleware) {
    /**
     * PayTR payment routes
     */
    Route::get('/paytr-redirect', [PaymentController::class, 'redirect'])->name('paytr.redirect');

    Route::get('/paytr-success', [PaymentController::class, 'success'])->name('paytr.success');

    Route::get('/paytr-cancel', [PaymentController::class, 'failure'])->name('paytr.cancel');

    Route::post('/paytr-callback', [PaymentController::class, 'callback'])
        ->name('paytr.callback')
        ->withoutMiddleware($csrfMiddleware);
});

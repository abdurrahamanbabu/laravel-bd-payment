<?php

declare(strict_types=1);

use Abdurrahaman\PaymentGateway\Http\Controllers\PaymentCallbackController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web'])->prefix('payment')->group(function () {
    Route::match(['get', 'post'], '/callback/{gateway}', [PaymentCallbackController::class, 'handle'])
        ->name('payment.callback');

    Route::match(['get', 'post'], '/ipn/{gateway}', [PaymentCallbackController::class, 'ipn'])
        ->name('payment.ipn');
});

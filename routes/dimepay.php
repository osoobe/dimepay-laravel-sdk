<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Osoobe\DimePay\Http\Controllers\CallbackController;
use Osoobe\DimePay\Http\Controllers\WebhookController;

Route::prefix(config('dimepay.routes.prefix', 'dimepay'))
    ->middleware(config('dimepay.routes.middleware', ['api']))
    ->group(function () {

        // Webhook: signature verified, deduped, stored and queued via
        // spatie/laravel-webhook-client. The route name is kept from v1.
        Route::post('/webhook', WebhookController::class)
            ->name('webhook-client-dimepay');

        // Callback — redirect landing after hosted payment page
        Route::get('/callback', [CallbackController::class, 'handle'])
            ->name('dimepay.callback');

    });

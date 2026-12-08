<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Environment
    |--------------------------------------------------------------------------
    |
    | Determines which base URL is used for API requests.
    | Supported: "sandbox", "production"
    |
    */
    'environment' => env('DIMEPAY_ENV', 'sandbox'),

    /*
    |--------------------------------------------------------------------------
    | API Credentials
    |--------------------------------------------------------------------------
    |
    | client_key — sent as the `X-Dime-Client` header (`ck_…`).
    | secret_key — sent as `Authorization: Bearer` (`sk_…`). Server-side only:
    |              never expose it to a browser or mobile app.
    |
    | Both must belong to the same API key, and a key only works in the
    | environment that issued it. Obtain them from your DimePay dashboard.
    |
    */
    'client_key' => env('DIMEPAY_CLIENT_KEY'),
    'secret_key' => env('DIMEPAY_SECRET_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Base URLs
    |--------------------------------------------------------------------------
    |
    | DimePay API v2. The SDK picks the URL for `environment`.
    | Override here if you're behind a proxy or DimePay changes endpoints.
    |
    | payment_page_urls — the Dime-hosted page buyers are sent to, to pay an
    | order (`{url}/e-order/{order token}`). Returned as `paymentUrl`.
    |
    */
    'base_urls' => [
        'production' => env('DIMEPAY_PRODUCTION_URL', 'https://api.dimepay.app/dapi/v2'),
        'sandbox' => env('DIMEPAY_SANDBOX_URL', 'https://sandbox.api.dimepay.app/dapi/v2'),
    ],

    'payment_page_urls' => [
        'production' => 'https://pay.dimepay.app',
        'sandbox' => 'https://pay.sandbox.dimepay.app',
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP Client Options
    |--------------------------------------------------------------------------
    |
    | timeout     — seconds before a request is aborted.
    | retries     — automatic retries after a connection failure or a 5xx.
    |               Only GET requests and requests sent with an
    |               `Idempotency-Key` are retried. Orders, sales, auths,
    |               hosted pages and refunds are never retried, because a
    |               retry could charge twice.
    | retry_delay — milliseconds to wait between retries.
    |
    */
    'timeout' => (int) env('DIMEPAY_TIMEOUT', 30),
    'retries' => (int) env('DIMEPAY_RETRIES', 2),
    'retry_delay' => (int) env('DIMEPAY_RETRY_DELAY', 500),

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    |
    | When enabled, all outgoing requests and incoming responses are logged.
    | Set `level` to "debug", "info", "warning", or "error".
    |
    */
    'logging' => [
        'enabled' => (bool) env('DIMEPAY_LOGGING', true),
        'channel' => env('DIMEPAY_LOG_CHANNEL', 'stack'),
        'level' => env('DIMEPAY_LOG_LEVEL', 'debug'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Routes
    |--------------------------------------------------------------------------
    |
    | Controls whether the package registers its built-in routes.
    | Built-in routes handle webhooks and payment callbacks.
    |
    | prefix     — URL prefix for all package routes.
    | middleware — middleware applied to all package routes.
    |
    */
    'routes' => [
        'enabled' => (bool) env('DIMEPAY_ROUTES_ENABLED', true),
        'prefix' => env('DIMEPAY_ROUTES_PREFIX', 'dimepay'),
        'middleware' => ['api'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook
    |--------------------------------------------------------------------------
    |
    | secret          — the endpoint's `signing_secret` (`whsec_…`), returned
    |                   once by `php artisan dimepay:webhook:register` or
    |                   when the secret is rotated. Every delivery's
    |                   `X-Dime-Signature` is verified against it.
    | previous_secret — while rotating, set this to the old secret so that
    |                   deliveries signed before the switch still verify.
    |                   Clear it once the rotation is done.
    |
    | Without a secret every delivery is rejected (fail closed). DimePay
    | retries for about 3 days, so nothing is lost while you set it.
    |
    */
    'webhook' => [
        'secret' => env('DIMEPAY_WEBHOOK_SECRET'),
        'previous_secret' => env('DIMEPAY_WEBHOOK_PREVIOUS_SECRET'),
    ],

    /*
    |--------------------------------------------------------------------------
    | JWT Signing (Dime Web SDK only)
    |--------------------------------------------------------------------------
    |
    | API requests are not signed. These settings apply only to
    | `DimePay::jwt()->sign()`, which signs the order claims your server
    | hands to the Dime Web SDK 2.x payment page.
    |
    | algorithm — HMAC algorithm (DimePay expects HS256).
    | ttl       — token time-to-live in seconds.
    |
    */
    'jwt' => [
        'algorithm' => env('DIMEPAY_JWT_ALGORITHM', 'HS256'),
        'ttl' => (int) env('DIMEPAY_JWT_TTL', 3600),
    ],

];

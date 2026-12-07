<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Osoobe\DimePay\Data\Orders\CreateOrderData;
use Osoobe\DimePay\Data\Payments\DirectPaymentData;
use Osoobe\DimePay\Tests\TestCase;

uses(TestCase::class)->in('Feature', 'Unit');

function sandboxConfig(array $overrides = []): array
{
    return array_merge([
        'environment' => 'sandbox',
        'client_key' => 'ck_test_dimepay_sdk_unit_tests',
        // Must be at least 32 chars (256 bits) for HS256
        'secret_key' => 'sk_test_dimepay_sdk_unit_tests_secret_key_256bit',
        'base_urls' => [
            'production' => 'https://api.dimepay.app/dapi/v2',
            'sandbox' => 'https://sandbox.api.dimepay.app/dapi/v2',
        ],
        'payment_page_urls' => [
            'production' => 'https://pay.dimepay.app',
            'sandbox' => 'https://pay.sandbox.dimepay.app',
        ],
        'timeout' => 30,
        'retries' => 2,
        'retry_delay' => 500,
        'logging' => ['enabled' => false, 'channel' => 'stack', 'level' => 'debug'],
        'routes' => ['enabled' => false, 'prefix' => 'dimepay', 'middleware' => ['api']],
        'webhook' => ['secret' => 'whsec_test_current_secret', 'previous_secret' => null],
        'jwt' => ['algorithm' => 'HS256', 'ttl' => 3600],
    ], $overrides);
}

/**
 * `[body, status]` for Http::response(...apiError(...)): a v2 error envelope.
 */
function apiError(int $status, string $type, string $code, string $message, ?string $param = null): array
{
    return [array_filter(['error' => array_filter(compact('type', 'code', 'message', 'param'))]), $status];
}

function makeOrderData(array $overrides = []): CreateOrderData
{
    return CreateOrderData::from(array_merge([
        'id' => '3f8a1e02-9c4d-4b71-a5e3-6d2f0b8c7a19',
        'total' => 5000,
        'subtotal' => 5000,
        'currency' => 'JMD',
        'email' => 'customer@example.com',
        'referenceTransactionId' => 'REF-001',
        'items' => [
            ['id' => 'item-1', 'name' => 'iMac', 'price' => 5000, 'quantity' => 1, 'sku' => 'IMAC-001'],
        ],
    ], $overrides));
}

function makeChargeData(array $overrides = []): DirectPaymentData
{
    return DirectPaymentData::from(array_merge([
        'id' => 'ORDER-001',
        'cardToken' => 'card_abc123',
        'total' => 5000,
        'subtotal' => 5000,
        'currency' => 'JMD',
        'email' => 'customer@example.com',
        'ipAddress' => '203.0.113.7',
        'referenceTransactionId' => 'REF-001',
    ], $overrides));
}

/** A v2 `Order` response body. */
function orderResponse(array $overrides = []): array
{
    return array_merge([
        'object' => 'order',
        'token' => 'ord_20261027_V1StGXR',
        'status' => 'PENDING',
        'currency' => 'JMD',
        'settlement_country' => null,
        'subtotal' => 5000,
        'total' => 5000,
        'tax' => 0,
        'shipping' => null,
        'tip' => null,
        'email' => 'customer@example.com',
        'customer' => null,
        'notes' => null,
        'fulfilled' => false,
        'recurring' => false,
        'subscription' => null,
        'line_items' => [
            ['name' => 'iMac', 'external_id' => 'item-1', 'sku' => 'IMAC-001', 'quantity' => 1, 'unit_amount' => 5000, 'description' => null, 'image_url' => null],
        ],
        'reference' => '3f8a1e02-9c4d-4b71-a5e3-6d2f0b8c7a19',
        'checkout_url' => 'https://pay.sandbox.dimepay.app/e-order/ord_20261027_V1StGXR',
        'metadata' => [],
        'bridge' => null,
        'created_at' => '2026-10-27T15:04:07.112Z',
        'updated_at' => '2026-10-27T15:04:07.112Z',
    ], $overrides);
}

/** A v2 `PaymentResult` response body. */
function paymentResult(array $overrides = []): array
{
    return array_merge([
        'object' => 'transaction',
        'token' => 'txn_20261027_PBFpP02',
        'status' => 'COMPLETE',
        'authorized' => true,
        'currency' => 'JMD',
        'amount' => 5000,
        'fees' => 150,
        'error_code' => null,
        'error_message' => null,
        'reference_transaction_id' => null,
        'last_four_digits' => '1111',
        'card_scheme' => 'VISA',
        'order' => ['token' => 'ord_20261027_V1StGXR'],
        'refund_fees' => null,
        'usd_conversion' => null,
        'bridge' => null,
        'created_at' => '2026-10-27T15:04:07.112Z',
    ], $overrides);
}

/**
 * The JSON body exactly as sent on the wire. (`$request->data()` on a faked request
 * returns the PHP array before encoding, so `5000.0` would not equal the `5000` sent.)
 */
function sentBody(Request $request): array
{
    return json_decode($request->body(), true) ?? [];
}

<?php

declare(strict_types=1);

/*
 * How an app can test its DimePay calls: fake the HTTP layer with Http::fake().
 * The README's "Testing Your App" section mirrors these.
 */

use Illuminate\Support\Facades\Http;
use Osoobe\DimePay\Facades\DimePay;

it('can fake order creation using Http::fake', function () {
    Http::fake(['*/orders' => Http::response(['token' => 'ord_fake123', 'status' => 'PENDING'], 201)]);

    $order = DimePay::orders()->create(makeOrderData());

    expect($order->token)->toBe('ord_fake123')
        ->and($order->paymentUrl)->toBe('https://pay.sandbox.dimepay.app/e-order/ord_fake123');
});

it('can fake a sale using Http::fake', function () {
    Http::fake(['*/payments/sale' => Http::response(['token' => 'txn_fake123', 'status' => 'COMPLETE'])]);

    $result = DimePay::payments()->sale(makeChargeData());

    expect($result->status)->toBe('COMPLETE');
});

it('makes no real http calls when Http::fake is used', function () {
    Http::fake(['*' => Http::response(['token' => 'ord_fake'], 201)]);

    DimePay::orders()->create(makeOrderData());

    Http::assertSentCount(1);
});

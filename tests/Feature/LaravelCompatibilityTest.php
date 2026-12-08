<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Osoobe\DimePay\Data\Orders\OrderResponseData;
use Osoobe\DimePay\Data\Payments\PaymentResponseData;
use Osoobe\DimePay\Events\OrderCreated;
use Osoobe\DimePay\Facades\DimePay;
use Osoobe\DimePay\Services\CardService;
use Osoobe\DimePay\Services\OrderService;
use Osoobe\DimePay\Services\PaymentService;
use Osoobe\DimePay\Services\TransactionService;
use Osoobe\DimePay\Services\WebhookService;
use Osoobe\DimePay\Support\JwtSigner;

// Smoke tests for each Laravel version in the CI matrix (12 and 13). The per-service tests cover behaviour.

it('runs on a supported Laravel version', function () {
    expect((int) Application::VERSION)->toBeGreaterThanOrEqual(12);
});

it('resolves the DimePay facade on the current Laravel version', function () {
    expect(DimePay::orders())->toBeInstanceOf(OrderService::class)
        ->and(DimePay::payments())->toBeInstanceOf(PaymentService::class)
        ->and(DimePay::cards())->toBeInstanceOf(CardService::class)
        ->and(DimePay::transactions())->toBeInstanceOf(TransactionService::class)
        ->and(DimePay::webhooks())->toBeInstanceOf(WebhookService::class)
        ->and(DimePay::jwt())->toBeInstanceOf(JwtSigner::class);
});

it('binds config correctly on the current Laravel version', function () {
    $config = config('dimepay');

    expect($config)->toBeArray()
        ->and($config['environment'])->toBe('sandbox')
        ->and($config['client_key'])->not->toBeEmpty()
        ->and($config['secret_key'])->not->toBeEmpty();
});

it('creates an order on the current Laravel version', function () {
    Http::fake(['*/orders' => Http::response(orderResponse(), 201)]);

    $order = DimePay::orders()->create(makeOrderData());

    expect($order)->toBeInstanceOf(OrderResponseData::class)
        ->and($order->token)->toBe('ord_20261027_V1StGXR')
        ->and($order->paymentUrl)->toBe('https://pay.sandbox.dimepay.app/e-order/ord_20261027_V1StGXR');
});

it('dispatches events via the Laravel event system on the current version', function () {
    Event::fake([OrderCreated::class]);
    Http::fake(['*/orders' => Http::response(orderResponse(), 201)]);

    DimePay::orders()->create(makeOrderData());

    Event::assertDispatched(OrderCreated::class);
});

it('handles Http facade faking correctly on the current Laravel version', function () {
    Http::fake(['*/payments/sale' => Http::response(paymentResult())]);

    $payment = DimePay::payments()->sale(makeChargeData());

    expect($payment)->toBeInstanceOf(PaymentResponseData::class)
        ->and($payment->token)->toBe('txn_20261027_PBFpP02')
        ->and($payment->status)->toBe('COMPLETE');

    Http::assertSentCount(1);
});

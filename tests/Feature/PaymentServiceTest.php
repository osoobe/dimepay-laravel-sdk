<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Osoobe\DimePay\Data\Payments\HostedPageResponseData;
use Osoobe\DimePay\Data\Payments\PaymentResponseData;
use Osoobe\DimePay\Events\HostedPaymentPageCreated;
use Osoobe\DimePay\Events\PaymentAuthorized;
use Osoobe\DimePay\Events\PaymentCaptured;
use Osoobe\DimePay\Events\PaymentIncremented;
use Osoobe\DimePay\Events\PaymentRefunded;
use Osoobe\DimePay\Events\PaymentSaleProcessed;
use Osoobe\DimePay\Events\PaymentVoided;
use Osoobe\DimePay\Exceptions\DimePayAuthException;
use Osoobe\DimePay\Exceptions\DimePayCardException;
use Osoobe\DimePay\Exceptions\DimePayServerException;
use Osoobe\DimePay\Facades\DimePay;

function hostedPageResult(): array
{
    return [
        'object' => 'order',
        'token' => 'ord_20261027_V1StGXR',
        'currency' => 'JMD',
        'checkout_url' => 'https://pay.sandbox.dimepay.app/e-order/ord_20261027_V1StGXR',
        'created_at' => '2026-10-27T15:04:07.112Z',
    ];
}

it('creates a hosted payment page from the order body', function () {
    Http::fake(['*/payments/hosted-page' => Http::response(hostedPageResult(), 201)]);

    $page = DimePay::payments()->hostedPage(makeOrderData());

    expect($page)->toBeInstanceOf(HostedPageResponseData::class)
        ->and($page->token)->toBe('ord_20261027_V1StGXR')
        ->and($page->paymentUrl)->toBe('https://pay.sandbox.dimepay.app/e-order/ord_20261027_V1StGXR');
    Http::assertSent(fn (Request $r) => $r->method() === 'POST'
        && $r->url() === 'https://sandbox.api.dimepay.app/dapi/v2/payments/hosted-page'
        && sentBody($r) === json_decode(json_encode(makeOrderData()->toPayload()), true));
});

it('gives the payment page, not your cart, as paymentUrl when you send checkoutUrl', function () {
    Http::fake(['*/payments/hosted-page' => Http::response(
        ['checkout_url' => 'https://shop.example.com/cart'] + hostedPageResult(), 201,
    )]);

    $page = DimePay::payments()->hostedPage(makeOrderData(['checkoutUrl' => 'https://shop.example.com/cart']));

    expect($page->checkoutUrl)->toBe('https://shop.example.com/cart')
        ->and($page->paymentUrl)->toBe('https://pay.sandbox.dimepay.app/e-order/ord_20261027_V1StGXR');
});

it('fires HostedPaymentPageCreated', function () {
    Event::fake([HostedPaymentPageCreated::class]);
    Http::fake(['*/payments/hosted-page' => Http::response(hostedPageResult(), 201)]);

    DimePay::payments()->hostedPage(makeOrderData());

    Event::assertDispatched(HostedPaymentPageCreated::class, fn ($e) => $e->response->token === 'ord_20261027_V1StGXR');
});

it('charges a stored card with the card token at the top level', function () {
    Http::fake(['*/payments/sale' => Http::response(paymentResult())]);

    $result = DimePay::payments()->sale(makeChargeData(['tax' => 0, 'metadata' => ['cart_id' => 'c1']]));

    expect($result)->toBeInstanceOf(PaymentResponseData::class)
        ->and($result->token)->toBe('txn_20261027_PBFpP02')
        ->and($result->status)->toBe('COMPLETE')
        ->and($result->lastFourDigits)->toBe('1111')
        ->and($result->order)->toBe(['token' => 'ord_20261027_V1StGXR']);
    Http::assertSent(fn (Request $r) => $r->url() === 'https://sandbox.api.dimepay.app/dapi/v2/payments/sale'
        && sentBody($r) === [
            'token' => 'card_abc123',
            'id' => 'ORDER-001',
            'currency' => 'JMD',
            'subtotal' => 5000,
            'total' => 5000,
            'tax' => 0,
            'discount' => 0,
            'email' => 'customer@example.com',
            'ipAddress' => '203.0.113.7',
            'referenceTransactionId' => 'REF-001',
            'metadata' => ['cart_id' => 'c1'],
            'send_receipt_email' => false,
        ]);
});

it('fires PaymentSaleProcessed', function () {
    Event::fake([PaymentSaleProcessed::class]);
    Http::fake(['*/payments/sale' => Http::response(paymentResult())]);

    DimePay::payments()->sale(makeChargeData());

    Event::assertDispatched(PaymentSaleProcessed::class, fn ($e) => $e->request->cardToken === 'card_abc123'
        && $e->response->token === 'txn_20261027_PBFpP02');
});

it('authorizes a stored card', function () {
    Event::fake([PaymentAuthorized::class]);
    Http::fake(['*/payments/auth' => Http::response(paymentResult(['status' => 'AUTHORISED']))]);

    $result = DimePay::payments()->authorize(makeChargeData());

    expect($result->status)->toBe('AUTHORISED');
    Http::assertSent(fn (Request $r) => $r->url() === 'https://sandbox.api.dimepay.app/dapi/v2/payments/auth'
        && sentBody($r)['token'] === 'card_abc123');
    Event::assertDispatched(PaymentAuthorized::class);
});

it('throws DimePayCardException on a decline and fires no success event', function () {
    Event::fake([PaymentSaleProcessed::class]);
    Http::fake(['*/payments/sale' => Http::response(...apiError(402, 'card_error', 'card_declined', 'Your card was declined.'))]);

    expect(fn () => DimePay::payments()->sale(makeChargeData()))
        ->toThrow(fn (DimePayCardException $e) => expect($e->getErrorCode())->toBe('card_declined')
            ->and($e->getMessage())->toBe('Your card was declined.'));

    Event::assertNotDispatched(PaymentSaleProcessed::class);
});

it('never retries a sale, because the outcome of a 500 is unknown', function () {
    Http::fake(['*/payments/sale' => Http::response(...apiError(500, 'api_error', 'processor_unavailable', 'No answer.'))]);

    expect(fn () => DimePay::payments()->sale(makeChargeData()))->toThrow(DimePayServerException::class);

    Http::assertSentCount(1);
});

it('raises an authorization by an amount', function () {
    Event::fake([PaymentIncremented::class]);
    Http::fake(['*/payments/increment' => Http::response(paymentResult(['status' => 'AUTHORISED', 'amount' => 5500]))]);

    $result = DimePay::payments()->increment('txn_20261027_PBFpP02', 500);

    expect($result->amount)->toBe(5500.0);
    Http::assertSent(fn (Request $r) => $r->method() === 'PUT'
        && sentBody($r) === ['transaction_id' => 'txn_20261027_PBFpP02', 'amount' => 500]);
    Event::assertDispatched(PaymentIncremented::class, fn ($e) => $e->transactionId === 'txn_20261027_PBFpP02' && $e->amount === 500.0);
});

it('captures and voids by transaction token', function (string $method, string $path, string $event) {
    Event::fake([$event]);
    Http::fake(["*/payments/{$path}" => Http::response(paymentResult())]);

    DimePay::payments()->{$method}('txn_20261027_PBFpP02');

    Http::assertSent(fn (Request $r) => $r->method() === 'PUT'
        && $r->url() === "https://sandbox.api.dimepay.app/dapi/v2/payments/{$path}"
        && sentBody($r) === ['transaction_id' => 'txn_20261027_PBFpP02']);
    Event::assertDispatched($event, fn ($e) => $e->transactionId === 'txn_20261027_PBFpP02');
})->with([
    'capture' => ['capture', 'capture', PaymentCaptured::class],
    'void' => ['void', 'void', PaymentVoided::class],
]);

it('refunds everything not yet refunded when no amount is given', function () {
    Event::fake([PaymentRefunded::class]);
    Http::fake(['*/payments/refund' => Http::response(paymentResult([
        'token' => 'txn_20261028_Rf00001',
        'status' => 'REFUND',
        'reference_transaction_id' => 'txn_20261027_PBFpP02',
    ]))]);

    $refund = DimePay::payments()->refund('txn_20261027_PBFpP02');

    expect($refund->status)->toBe('REFUND')
        ->and($refund->referenceTransactionId)->toBe('txn_20261027_PBFpP02');
    Http::assertSent(fn (Request $r) => sentBody($r) === ['transaction_id' => 'txn_20261027_PBFpP02']);
    Event::assertDispatched(PaymentRefunded::class, fn ($e) => $e->amount === null && $e->response->status === 'REFUND');
});

it('sends a partial refund amount', function () {
    Event::fake([PaymentRefunded::class]);
    Http::fake(['*/payments/refund' => Http::response(paymentResult(['status' => 'PARTIAL_REFUND', 'amount' => 1250.5]))]);

    DimePay::payments()->refund('txn_20261027_PBFpP02', 1250.50);

    Http::assertSent(fn (Request $r) => sentBody($r) === ['transaction_id' => 'txn_20261027_PBFpP02', 'amount' => 1250.5]);
    Event::assertDispatched(PaymentRefunded::class, fn ($e) => $e->amount === 1250.5);
});

it('never retries a refund', function () {
    Http::fake(['*/payments/refund' => Http::response(...apiError(503, 'api_error', 'unavailable', 'Try later.'))]);

    expect(fn () => DimePay::payments()->refund('txn_1'))->toThrow(DimePayServerException::class);

    Http::assertSentCount(1);
});

it('throws DimePayAuthException on 401', function () {
    Http::fake(['*/payments/*' => Http::response(...apiError(401, 'invalid_request_error', 'unauthorized', 'Bad key.'))]);

    expect(fn () => DimePay::payments()->hostedPage(makeOrderData()))->toThrow(DimePayAuthException::class);
});

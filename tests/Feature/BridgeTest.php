<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Osoobe\DimePay\Data\Payments\BridgeRefundOptionsData;
use Osoobe\DimePay\Data\Shared\BridgePaymentData;
use Osoobe\DimePay\Exceptions\DimePayAuthException;
use Osoobe\DimePay\Exceptions\DimePayNotFoundException;
use Osoobe\DimePay\Exceptions\DimePayValidationException;
use Osoobe\DimePay\Facades\DimePay;

const LINKED_MERCHANT = 'brm_9CKxgfQk_jDKOHNVm_H8696T87_2alsOAP';

it('takes an order for a linked merchant, marketplace keeping a fee', function () {
    Http::fake(['*/orders' => Http::response(orderResponse(), 201)]);

    DimePay::orders()->create(makeOrderData([
        'bridge' => new BridgePaymentData(destination: LINKED_MERCHANT, fee: 10),
    ]));

    Http::assertSent(fn (Request $r) => sentBody($r)['bridge'] === ['destination' => LINKED_MERCHANT, 'fee' => 10]);
});

it('sends merchant_of_record and amount in snake_case', function () {
    Http::fake(['*/orders' => Http::response(orderResponse(), 201)]);

    DimePay::orders()->create(makeOrderData([
        'bridge' => ['destination' => LINKED_MERCHANT, 'merchantOfRecord' => BridgePaymentData::MARKETPLACE, 'amount' => 4900],
    ]));

    Http::assertSent(fn (Request $r) => sentBody($r)['bridge'] === [
        'destination' => LINKED_MERCHANT,
        'merchant_of_record' => 'marketplace',
        'amount' => 4900,
    ]);
});

it('charges a stored card for a linked merchant', function () {
    Http::fake(['*/payments/sale' => Http::response(paymentResult())]);

    DimePay::payments()->sale(makeChargeData([
        'bridge' => new BridgePaymentData(destination: LINKED_MERCHANT, merchantOfRecord: BridgePaymentData::LINKED_MERCHANT, fee: 25),
    ]));

    Http::assertSent(fn (Request $r) => sentBody($r)['bridge'] === [
        'destination' => LINKED_MERCHANT,
        'merchant_of_record' => 'linked_merchant',
        'fee' => 25,
    ]);
});

it('exposes the Bridge breakdown on the order', function () {
    Http::fake(['*/orders/*' => Http::response(orderResponse([
        'bridge' => ['destination' => LINKED_MERCHANT, 'merchant_of_record' => 'marketplace', 'fee' => 10, 'linked_amount' => 4990],
    ]))]);

    $order = DimePay::orders()->find('ord_20261027_V1StGXR');

    expect($order->bridge['linked_amount'])->toBe(4990);
});

it('says who funds a partial Bridge refund', function () {
    Http::fake(['*/payments/refund' => Http::response(paymentResult(['status' => 'PARTIAL_REFUND']))]);

    DimePay::payments()->refund('txn_20261027_PBFpP02', 500, new BridgeRefundOptionsData(
        refundFromLinkedAccount: true,
        refundBridgeFee: false,
    ));

    Http::assertSent(fn (Request $r) => sentBody($r) === [
        'transaction_id' => 'txn_20261027_PBFpP02',
        'amount' => 500,
        'bridge' => ['refund_from_linked_account' => true, 'refund_bridge_fee' => false],
    ]);
});

it('leaves bridge out of a refund with no options set', function () {
    Http::fake(['*/payments/refund' => Http::response(paymentResult())]);

    DimePay::payments()->refund('txn_1', 500, new BridgeRefundOptionsData);

    Http::assertSent(fn (Request $r) => sentBody($r) === ['transaction_id' => 'txn_1', 'amount' => 500]);
});

it('maps Bridge errors to exceptions', function (array $error, string $class) {
    Http::fake(['*/orders' => Http::response(...$error)]);

    expect(fn () => DimePay::orders()->create(makeOrderData([
        'bridge' => new BridgePaymentData(destination: LINKED_MERCHANT, fee: 10, amount: 4900),
    ])))->toThrow($class);
})->with([
    'fee and amount both sent' => [apiError(400, 'invalid_request_error', 'parameter_invalid', 'Send fee or amount, not both.', 'bridge'), DimePayValidationException::class],
    'Bridge not enabled' => [apiError(403, 'invalid_request_error', 'bridge_not_enabled', 'Dime Bridge is not enabled.'), DimePayAuthException::class],
    'not a linked merchant' => [apiError(404, 'invalid_request_error', 'resource_missing', 'No such linked merchant.', 'bridge.destination'), DimePayNotFoundException::class],
]);

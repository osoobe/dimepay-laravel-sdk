<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Osoobe\DimePay\Data\Transactions\TransactionData;
use Osoobe\DimePay\Exceptions\DimePayValidationException;
use Osoobe\DimePay\Facades\DimePay;

function transactionResult(array $overrides = []): array
{
    return array_merge([
        'object' => 'transaction',
        'token' => 'txn_20261027_PBFpP02',
        'status' => 'COMPLETE',
        'currency' => 'JMD',
        'amount' => 5000,
        'final_amount' => 4850,
        'consumer_fee' => null,
        'tip_value' => null,
        'fees' => 150,
        'source' => 'CARD',
        'description' => null,
        'authorized' => true,
        'captured' => true,
        'refunded' => false,
        'voided' => false,
        'settled' => false,
        'last_four_digits' => '1111',
        'card_scheme' => 'VISA',
        'customer_id' => null,
        'reference_transaction_id' => null,
        'subscription' => null,
        'entity' => ['object' => 'order', 'token' => 'ord_20261027_V1StGXR', 'status' => 'COMPLETE'],
        'error_code' => null,
        'error_message' => null,
        'refund_fees' => null,
        'usd_conversion' => null,
        'bridge' => null,
        'created_at' => '2026-10-27T15:04:07.112Z',
    ], $overrides);
}

it('lists transactions with filters as a CursorPage', function () {
    Http::fake(['*/transactions*' => Http::response([
        'object' => 'list',
        'data' => [transactionResult()],
        'has_more' => false,
    ])]);

    $page = DimePay::transactions()->list(['order_id' => 'ORDER-001', 'status' => 'COMPLETE', 'include_bridged' => false]);

    expect($page)->toHaveCount(1)
        ->and($page->hasMore)->toBeFalse()
        ->and($page->data[0])->toBeInstanceOf(TransactionData::class)
        ->and($page->data[0]->finalAmount)->toBe(4850.0)
        ->and($page->data[0]->captured)->toBeTrue()
        ->and($page->data[0]->entity['token'])->toBe('ord_20261027_V1StGXR');
    Http::assertSent(fn (Request $r) => $r->method() === 'GET'
        && $r->url() === 'https://sandbox.api.dimepay.app/dapi/v2/transactions?order_id=ORDER-001&status=COMPLETE&include_bridged=false');
});

it('pages through transactions with the same filters and tenant credentials', function () {
    Http::fake(['*/transactions*' => Http::sequence()
        ->push(['object' => 'list', 'data' => [transactionResult(['token' => 'txn_1'])], 'has_more' => true])
        ->push(['object' => 'list', 'data' => [transactionResult(['token' => 'txn_2'])], 'has_more' => false]),
    ]);

    $transactions = DimePay::withConfig(['client_key' => 'ck_tenant_b', 'secret_key' => 'sk_tenant_b'])
        ->transactions()
        ->list(['status' => 'COMPLETE', 'limit' => 1])
        ->autoPaging()
        ->all();

    expect($transactions)->toHaveCount(2)
        ->and($transactions[1]->token)->toBe('txn_2');
    Http::assertSent(fn (Request $r) => $r->url() === 'https://sandbox.api.dimepay.app/dapi/v2/transactions?status=COMPLETE&limit=1&starting_after=txn_1'
        && $r->header('X-Dime-Client') === ['ck_tenant_b']);
});

it('retrieves a transaction by token', function () {
    Http::fake(['*/transactions/*' => Http::response(transactionResult(['status' => 'REFUND', 'reference_transaction_id' => 'txn_20261026_Orig001']))]);

    $transaction = DimePay::transactions()->find('txn_20261027_PBFpP02');

    expect($transaction->status)->toBe('REFUND')
        ->and($transaction->referenceTransactionId)->toBe('txn_20261026_Orig001');
    Http::assertSent(fn (Request $r) => $r->url() === 'https://sandbox.api.dimepay.app/dapi/v2/transactions/txn_20261027_PBFpP02');
});

it('rejects an unrecognized filter value', function () {
    Http::fake(['*/transactions*' => Http::response(...apiError(400, 'invalid_request_error', 'parameter_invalid', 'Unknown status.', 'status'))]);

    expect(fn () => DimePay::transactions()->list(['status' => 'NOPE']))->toThrow(DimePayValidationException::class);
});

it('uses per-tenant credentials via withConfig', function () {
    Http::fake(['*/transactions/*' => Http::response(transactionResult())]);

    DimePay::withConfig(['client_key' => 'ck_tenant_b', 'secret_key' => 'sk_tenant_b'])
        ->transactions()
        ->find('txn_20261027_PBFpP02');

    Http::assertSent(fn (Request $r) => $r->header('X-Dime-Client') === ['ck_tenant_b']
        && $r->header('Authorization') === ['Bearer sk_tenant_b']);
});

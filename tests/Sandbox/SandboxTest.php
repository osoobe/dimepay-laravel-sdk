<?php

declare(strict_types=1);

/**
 * Live integration tests against the DimePay v2 sandbox. Not part of the default suite.
 *
 * Usage:
 *   DIMEPAY_CLIENT_KEY=ck_xxx DIMEPAY_SECRET_KEY=sk_xxx vendor/bin/pest tests/Sandbox --group sandbox
 *
 * Optional, to unlock more flows:
 *   DIMEPAY_TEST_CARD_TOKEN=crd_xxx            charge flows (sale, auth, capture, void, increment, refund)
 *   DIMEPAY_TEST_CARD_REQUEST_TOKEN=crq_xxx    verify + find: open a request, enter a test card on its
 *                                              card_url, then run this (sandbox amount is always 65)
 *   DIMEPAY_TEST_BRIDGE_DESTINATION=brm_xxx    Dime Bridge orders, for an account with a linked merchant
 */

use Illuminate\Support\Str;
use Osoobe\DimePay\Data\Cards\CardRequestData;
use Osoobe\DimePay\Data\Orders\CreateOrderData;
use Osoobe\DimePay\Data\Payments\DirectPaymentData;
use Osoobe\DimePay\Data\Payments\PaymentResponseData;
use Osoobe\DimePay\Data\Shared\BridgePaymentData;
use Osoobe\DimePay\Exceptions\DimePayException;
use Osoobe\DimePay\Exceptions\DimePayValidationException;
use Osoobe\DimePay\Http\DimePayClient;
use Osoobe\DimePay\Services\CardService;
use Osoobe\DimePay\Services\OrderService;
use Osoobe\DimePay\Services\PaymentService;
use Osoobe\DimePay\Services\TransactionService;
use Osoobe\DimePay\Tests\Sandbox\TestCards;
use Osoobe\DimePay\Tests\TestCase;

uses(TestCase::class)->group('sandbox');

beforeEach(function () {
    if (!getenv('DIMEPAY_CLIENT_KEY') || !getenv('DIMEPAY_SECRET_KEY')) {
        $this->markTestSkipped('Set DIMEPAY_CLIENT_KEY and DIMEPAY_SECRET_KEY (sandbox keys) to run the sandbox suite.');
    }
});

// ─────────────────────────────────────────────────────────────
// Config & helpers
// ─────────────────────────────────────────────────────────────

function liveClient(): DimePayClient
{
    return new DimePayClient([
        'environment' => 'sandbox',
        'client_key' => (string) getenv('DIMEPAY_CLIENT_KEY'),
        'secret_key' => (string) getenv('DIMEPAY_SECRET_KEY'),
        'timeout' => 30,
        'retries' => 1,
        'retry_delay' => 500,
        'logging' => ['enabled' => false],
    ]);
}

function liveOrders(): OrderService
{
    return new OrderService(liveClient());
}

function livePayments(): PaymentService
{
    return new PaymentService(liveClient());
}

function liveCards(): CardService
{
    return new CardService(liveClient());
}

function liveTransactions(): TransactionService
{
    return new TransactionService(liveClient());
}

function liveOrderData(array $overrides = []): CreateOrderData
{
    return CreateOrderData::from(array_merge([
        'id' => (string) Str::uuid(),
        'total' => 5000,
        'subtotal' => 5000,
        'currency' => 'JMD',
        'email' => 'test@example.com',
        'referenceTransactionId' => 'REF-'.uniqid(),
        'redirectUrl' => 'https://example.com/callback',
        'orderComments' => 'Sandbox test',
        'metadata' => ['suite' => 'dimepay-sdk-sandbox'],
        'items' => [
            ['id' => 'item-1', 'name' => 'Test Item', 'price' => 5000, 'quantity' => 1, 'sku' => 'TEST-001', 'shortDescription' => 'A test item'],
        ],
    ], $overrides));
}

function liveChargeData(string $cardToken, array $overrides = []): DirectPaymentData
{
    return DirectPaymentData::from(array_merge([
        'id' => (string) Str::uuid(),
        'cardToken' => $cardToken,
        'total' => 5000,
        'subtotal' => 5000,
        'currency' => 'JMD',
        'email' => 'test@example.com',
        'ipAddress' => '203.0.113.7',
        'referenceTransactionId' => 'REF-'.uniqid(),
    ], $overrides));
}

function livePerson(): array
{
    return [
        'name' => 'Michael Scott',
        'email' => 'mscott@example.com',
        'phone' => '+18765551234',
        'street' => '555 Lackawanna Ave',
        'city' => 'Scranton',
        'stateOrProvinceName' => 'Pennsylvania',
        'postalCode' => '18508',
        'countryName' => 'United States',
        'countryCode' => 'US',
    ];
}

/**
 * Run a sandbox call; on failure, dump DimePay's error before rethrowing.
 */
function live(callable $call): mixed
{
    try {
        return $call();
    } catch (DimePayException $e) {
        dump([
            'status' => $e->getStatus(),
            'type' => $e->getErrorType(),
            'code' => $e->getErrorCode(),
            'param' => $e->getParam(),
            'message' => $e->getMessage(),
        ]);

        throw $e;
    }
}

function liveCardToken(): string
{
    return getenv('DIMEPAY_TEST_CARD_TOKEN') ?: test()->markTestSkipped('Set DIMEPAY_TEST_CARD_TOKEN');
}

/**
 * Right after a sale, a refund fails with 400 "ledger is not found" until DimePay has booked the sale
 * (under 30 seconds in sandbox). That error means nothing was refunded, so only it is retried.
 */
function liveRefundOnceBooked(string $transactionToken, ?float $amount = null): PaymentResponseData
{
    $deadline = time() + 90;

    while (true) {
        try {
            return livePayments()->refund($transactionToken, $amount);
        } catch (DimePayValidationException $e) {
            if (!str_contains($e->getMessage(), 'ledger is not found') || time() >= $deadline) {
                throw $e;
            }

            sleep(5);
        }
    }
}

// ─────────────────────────────────────────────────────────────
// Status
// ─────────────────────────────────────────────────────────────

it('reaches the v2 sandbox without keys', function () {
    expect(live(fn () => liveClient()->ping()))->toBe(['status' => 'ok', 'version' => 'v2']);
});

it('accepts the sandbox keys', function () {
    expect(live(fn () => liveClient()->get('/webhook-event-types'))['data'] ?? [])->toContain('payment.succeeded');
});

// ─────────────────────────────────────────────────────────────
// Orders
// ─────────────────────────────────────────────────────────────

it('creates an order, then finds it by token and by origin_id', function () {
    $data = liveOrderData();
    $order = live(fn () => liveOrders()->create($data));

    expect($order->token)->not->toBeEmpty()
        ->and($order->status)->toBe('PENDING')
        ->and($order->reference)->toBe($data->id)
        ->and($order->paymentUrl)->toBe('https://pay.sandbox.dimepay.app/e-order/'.$order->token);
    dump(['✓ pay at' => $order->paymentUrl]);

    $found = live(fn () => liveOrders()->find($order->token));
    expect($found->token)->toBe($order->token)
        ->and($found->metadata)->toBe(['suite' => 'dimepay-sdk-sandbox']);

    $page = live(fn () => liveOrders()->list(['origin_id' => $data->id]));
    expect(collect($page->data)->pluck('token')->all())->toContain($order->token);
});

it('walks order pages with autoPaging without repeating an order', function () {
    // Make sure there is more than one page of 2.
    foreach (range(1, 3) as $i) {
        live(fn () => liveOrders()->create(liveOrderData()));
    }

    $first = live(fn () => liveOrders()->list(['limit' => 2]));
    $tokens = live(fn () => $first->autoPaging()->take(5)->map(fn ($order) => $order->token)->all());

    expect($first->hasMore)->toBeTrue()
        ->and($tokens)->toHaveCount(5)
        ->and(array_unique($tokens))->toHaveCount(5)
        ->and(array_slice($tokens, 0, 2))->toBe(collect($first->data)->pluck('token')->all());
});

it('creates an order with billing and shipping person and several items', function () {
    $order = live(fn () => liveOrders()->create(liveOrderData([
        'total' => 10000,
        'subtotal' => 10000,
        'billingPerson' => livePerson(),
        'shippingPerson' => livePerson(),
        'items' => [
            ['id' => 'item-1', 'name' => 'Item One', 'price' => 4000, 'quantity' => 1],
            ['id' => 'item-2', 'name' => 'Item Two', 'price' => 3000, 'quantity' => 1],
            ['id' => 'item-3', 'name' => 'Item Three', 'price' => 1500, 'quantity' => 2],
        ],
    ])));

    expect($order->lineItems)->toHaveCount(3)
        ->and($order->lineItems[2]->quantity)->toBe(2);
});

it('rejects a total under the currency minimum', function () {
    expect(fn () => live(fn () => liveOrders()->create(liveOrderData(['total' => 100, 'subtotal' => 100]))))
        ->toThrow(DimePayException::class);
});

// ─────────────────────────────────────────────────────────────
// Hosted payment page
// ─────────────────────────────────────────────────────────────

it('creates a hosted payment page', function (bool $tokenize) {
    $page = live(fn () => livePayments()->hostedPage(liveOrderData(['tokenize' => $tokenize])));

    expect($page->paymentUrl)->toBe('https://pay.sandbox.dimepay.app/e-order/'.$page->token);
    dump(['✓ hosted page'.($tokenize ? ' (tokenize)' : '') => $page->paymentUrl]);
})->with(['plain' => false, 'tokenize' => true]);

// ─────────────────────────────────────────────────────────────
// Card tokenization
// ─────────────────────────────────────────────────────────────

it('opens and retrieves a card tokenization request', function () {
    $request = live(fn () => liveCards()->requestToken(new CardRequestData(
        webhookUrl: 'https://example.com/hooks/card',
        id: 'CARD-REQ-'.uniqid(),
        currency: 'JMD',
        redirectUrl: 'https://example.com/card-saved',
    )));

    expect($request->cardUrl)->not->toBeEmpty()
        ->and($request->status)->toBe('STARTED');
    dump(['✓ enter a test card at' => $request->cardUrl, 'then set DIMEPAY_TEST_CARD_REQUEST_TOKEN' => $request->token]);

    expect(live(fn () => liveCards()->findRequest($request->token))->token)->toBe($request->token);
});

it('verifies a card request and returns the card token', function () {
    $requestToken = getenv('DIMEPAY_TEST_CARD_REQUEST_TOKEN') ?: $this->markTestSkipped('Set DIMEPAY_TEST_CARD_REQUEST_TOKEN');

    if (live(fn () => liveCards()->findRequest($requestToken))->status === 'VERIFICATION') {
        live(fn () => liveCards()->verify($requestToken, 65));
    }

    $card = live(fn () => liveCards()->find($requestToken));

    expect($card->token)->not->toBeEmpty();
    dump(['✓ set DIMEPAY_TEST_CARD_TOKEN' => $card->token]);
});

// ─────────────────────────────────────────────────────────────
// Recurring
// ─────────────────────────────────────────────────────────────

it('creates a subscription order', function (string $frequency, int $cycles) {
    $order = live(fn () => liveOrders()->create(liveOrderData([
        'total' => 49,
        'subtotal' => 49,
        'currency' => 'USD',
        'isSubscription' => true,
        'tokenize' => true,
        'billingPerson' => livePerson(),
        'subscriptionInstructions' => ['recurringFrequency' => $frequency, 'billingCycles' => $cycles],
        'items' => [['id' => 'PLAN', 'name' => "{$frequency} plan", 'price' => 49, 'quantity' => 1]],
    ])));

    expect($order->token)->not->toBeEmpty();
})->with([
    'weekly' => ['WEEKLY', 52],
    'monthly' => ['MONTHLY', 12],
    'yearly' => ['YEARLY', 3],
]);

// ─────────────────────────────────────────────────────────────
// Dime Bridge
// ─────────────────────────────────────────────────────────────

it('creates a Bridge order for a linked merchant', function () {
    $destination = getenv('DIMEPAY_TEST_BRIDGE_DESTINATION') ?: $this->markTestSkipped('Set DIMEPAY_TEST_BRIDGE_DESTINATION');

    $order = live(fn () => liveOrders()->create(liveOrderData([
        'bridge' => new BridgePaymentData(destination: $destination, fee: 100),
    ])));

    expect($order->bridge)->not->toBeNull();
});

// ─────────────────────────────────────────────────────────────
// Charging a stored card (DIMEPAY_TEST_CARD_TOKEN)
// ─────────────────────────────────────────────────────────────

it('processes a sale and finds its transaction', function () {
    $data = liveChargeData(liveCardToken());
    $sale = live(fn () => livePayments()->sale($data));

    expect($sale->status)->toBe('COMPLETE');

    $page = live(fn () => liveTransactions()->list(['order_id' => $data->id]));
    expect(collect($page->data)->pluck('token')->all())->toContain($sale->token)
        ->and(live(fn () => liveTransactions()->find($sale->token))->status)->toBe('COMPLETE');
});

it('authorizes, raises, then captures', function () {
    $auth = live(fn () => livePayments()->authorize(liveChargeData(liveCardToken())));
    expect($auth->status)->toBe('AUTHORISED');

    $raised = live(fn () => livePayments()->increment($auth->token, 500));
    expect($raised->status)->toBe('AUTHORISED');

    expect(live(fn () => livePayments()->capture($auth->token))->status)->toBe('COMPLETE');
});

it('authorizes then voids', function () {
    $auth = live(fn () => livePayments()->authorize(liveChargeData(liveCardToken())));

    expect(live(fn () => livePayments()->void($auth->token))->status)->toBe('VOID');
});

it('refunds part of a sale, then the rest', function () {
    $sale = live(fn () => livePayments()->sale(liveChargeData(liveCardToken())));

    $partial = live(fn () => liveRefundOnceBooked($sale->token, 1000));
    expect($partial->status)->toBe('PARTIAL_REFUND')
        ->and($partial->referenceTransactionId)->toBe($sale->token);

    expect(live(fn () => liveRefundOnceBooked($sale->token))->status)->toBe('REFUND');
});

// ─────────────────────────────────────────────────────────────
// Hosted pages to pay by hand with a test card
// ─────────────────────────────────────────────────────────────

it('creates a hosted page to pay with a test card', function (array $card) {
    $page = live(fn () => livePayments()->hostedPage(liveOrderData()));

    dump([
        "✓ {$card['brand']}" => $page->paymentUrl,
        'number' => $card['number'],
        'expiry' => $card['expiration_date'],
        'cvv' => $card['cvv'],
    ]);
})->with([
    'visa' => [TestCards::VISA],
    'mastercard' => [TestCards::MASTERCARD],
    'amex' => [TestCards::AMEX],
]);

<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Osoobe\DimePay\Contracts\DimePayClientInterface;
use Osoobe\DimePay\Contracts\OrderServiceInterface;
use Osoobe\DimePay\Data\Orders\LineItemData;
use Osoobe\DimePay\Data\Orders\OrderItemData;
use Osoobe\DimePay\Data\Orders\OrderResponseData;
use Osoobe\DimePay\Data\Shared\PersonData;
use Osoobe\DimePay\Events\OrderCreated;
use Osoobe\DimePay\Exceptions\DimePayAuthException;
use Osoobe\DimePay\Exceptions\DimePayNotFoundException;
use Osoobe\DimePay\Exceptions\DimePayServerException;
use Osoobe\DimePay\Facades\DimePay;

it('creates an order with a plain JSON v2 body', function () {
    Http::fake(['*/orders' => Http::response(orderResponse(), 201)]);

    DimePay::orders()->create(makeOrderData([
        'tax' => 100,
        'orderComments' => 'Deliver by Friday',
        'redirectUrl' => 'https://shop.example.com/thanks',
        'metadata' => ['cart_id' => 'cart_8812'],
    ]));

    Http::assertSent(fn (Request $r) => $r->method() === 'POST'
        && $r->url() === 'https://sandbox.api.dimepay.app/dapi/v2/orders'
        && sentBody($r) === [
            'id' => '3f8a1e02-9c4d-4b71-a5e3-6d2f0b8c7a19',
            'currency' => 'JMD',
            'subtotal' => 5000,
            'total' => 5000,
            'tax' => 100,
            'shipping' => 0,
            'discount' => 0,
            'email' => 'customer@example.com',
            'referenceTransactionId' => 'REF-001',
            'items' => [
                ['id' => 'item-1', 'name' => 'iMac', 'price' => 5000, 'quantity' => 1, 'sku' => 'IMAC-001'],
            ],
            'orderComments' => 'Deliver by Friday',
            'is_subscription' => false,
            'tokenize' => false,
            'send_receipt_email' => false,
            'redirectUrl' => 'https://shop.example.com/thanks',
            'metadata' => ['cart_id' => 'cart_8812'],
        ]);
});

it('returns the order with the payment page url', function () {
    Http::fake(['*/orders' => Http::response(orderResponse(), 201)]);

    $order = DimePay::orders()->create(makeOrderData());

    expect($order)->toBeInstanceOf(OrderResponseData::class)
        ->and($order->token)->toBe('ord_20261027_V1StGXR')
        ->and($order->status)->toBe('PENDING')
        ->and($order->total)->toBe(5000.0)
        ->and($order->reference)->toBe('3f8a1e02-9c4d-4b71-a5e3-6d2f0b8c7a19')
        ->and($order->paymentUrl)->toBe('https://pay.sandbox.dimepay.app/e-order/ord_20261027_V1StGXR')
        ->and($order->lineItems[0])->toBeInstanceOf(LineItemData::class)
        ->and($order->lineItems[0]->externalId)->toBe('item-1')
        ->and($order->lineItems[0]->unitAmount)->toBe(5000.0);
});

it('uses the production payment page in production', function () {
    config(['dimepay.environment' => 'production']);
    $this->app->forgetInstance(DimePayClientInterface::class);
    $this->app->forgetInstance(OrderServiceInterface::class);
    Http::fake(['*/orders' => Http::response(orderResponse(), 201)]);

    $order = DimePay::orders()->create(makeOrderData());

    expect($order->paymentUrl)->toBe('https://pay.dimepay.app/e-order/ord_20261027_V1StGXR');
    Http::assertSent(fn (Request $r) => $r->url() === 'https://api.dimepay.app/dapi/v2/orders');
});

it('sends items and contacts with v2 keys, whether given as objects or arrays', function () {
    Http::fake(['*/orders' => Http::response(orderResponse(), 201)]);

    DimePay::orders()->create(makeOrderData([
        'items' => [
            new OrderItemData(name: 'Book', price: 500, quantity: 2, shortDescription: 'Hardcover', imageUrl: 'https://example.com/b.jpg'),
            ['name' => 'Pen', 'price' => 50],
        ],
        'billingPerson' => new PersonData(name: 'Michael Scott', email: 'm@example.com', countryCode: 'US'),
        'shippingPerson' => ['name' => 'Dwight Schrute', 'city' => 'Scranton', 'stateOrProvinceName' => 'PA'],
    ]));

    Http::assertSent(fn (Request $r) => sentBody($r)['items'] === [
        ['name' => 'Book', 'price' => 500, 'quantity' => 2, 'shortDescription' => 'Hardcover', 'imageUrl' => 'https://example.com/b.jpg'],
        ['name' => 'Pen', 'price' => 50, 'quantity' => 1],
    ]
        && sentBody($r)['billingPerson'] === ['name' => 'Michael Scott', 'email' => 'm@example.com', 'countryCode' => 'US']
        && sentBody($r)['shippingPerson'] === ['name' => 'Dwight Schrute', 'city' => 'Scranton', 'stateOrProvinceName' => 'PA']);
});

it('leaves out optional fields that are not set', function () {
    Http::fake(['*/orders' => Http::response(orderResponse(), 201)]);

    DimePay::orders()->create(makeOrderData(['items' => []]));

    Http::assertSent(function (Request $r) {
        foreach (['items', 'billingPerson', 'shippingPerson', 'description', 'bridge', 'subscription_instructions',
            'settlement_country', 'merchant_descriptor_override', 'redirectUrl', 'checkoutUrl', 'metadata', 'orderComments'] as $key) {
            if (array_key_exists($key, sentBody($r))) {
                return false;
            }
        }

        return true;
    });
});

it('sends settlement country, statement descriptor and receipt flag in snake_case', function () {
    Http::fake(['*/orders' => Http::response(orderResponse(), 201)]);

    DimePay::orders()->create(makeOrderData([
        'settlementCountry' => 'TT',
        'merchantDescriptorOverride' => 'JANES STORE',
        'sendReceiptEmail' => true,
        'checkoutUrl' => 'https://shop.example.com/cart',
    ]));

    Http::assertSent(fn (Request $r) => $r['settlement_country'] === 'TT'
        && $r['merchant_descriptor_override'] === 'JANES STORE'
        && $r['send_receipt_email'] === true
        && $r['checkoutUrl'] === 'https://shop.example.com/cart');
});

it('fires OrderCreated with the request and the created order', function () {
    Event::fake([OrderCreated::class]);
    Http::fake(['*/orders' => Http::response(orderResponse(), 201)]);

    $data = makeOrderData();
    DimePay::orders()->create($data);

    Event::assertDispatched(OrderCreated::class, fn (OrderCreated $e) => $e->request === $data
        && $e->response->token === 'ord_20261027_V1StGXR');
});

it('never retries order creation, because a retry creates a second order', function () {
    Event::fake([OrderCreated::class]);
    Http::fake(['*/orders' => Http::response(...apiError(500, 'api_error', 'internal', 'Oops.'))]);

    expect(fn () => DimePay::orders()->create(makeOrderData()))->toThrow(DimePayServerException::class);

    Http::assertSentCount(1);
    Event::assertNotDispatched(OrderCreated::class);
});

it('finds an order by its token, unsigned', function () {
    Http::fake(['*/orders/*' => Http::response(orderResponse(['status' => 'COMPLETE']))]);

    $order = DimePay::orders()->find('ord_20261027_V1StGXR');

    expect($order->status)->toBe('COMPLETE')
        ->and($order->paymentUrl)->toBe('https://pay.sandbox.dimepay.app/e-order/ord_20261027_V1StGXR');
    Http::assertSent(fn (Request $r) => $r->method() === 'GET'
        && $r->url() === 'https://sandbox.api.dimepay.app/dapi/v2/orders/ord_20261027_V1StGXR');
});

it('lists orders with filters as a CursorPage', function () {
    Http::fake(['*/orders*' => Http::response([
        'object' => 'list',
        'data' => [orderResponse(), orderResponse(['token' => 'ord_20261027_Bx87TxQ'])],
        'has_more' => true,
    ])]);

    $page = DimePay::orders()->list(['origin_id' => '3f8a1e02-9c4d-4b71-a5e3-6d2f0b8c7a19', 'limit' => 2]);

    expect($page)->toHaveCount(2)
        ->and($page->data[0])->toBeInstanceOf(OrderResponseData::class)
        ->and($page->data[1]->paymentUrl)->toBe('https://pay.sandbox.dimepay.app/e-order/ord_20261027_Bx87TxQ')
        ->and($page->hasMore)->toBeTrue()
        ->and($page->lastToken())->toBe('ord_20261027_Bx87TxQ');
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/orders?origin_id=3f8a1e02-9c4d-4b71-a5e3-6d2f0b8c7a19&limit=2'));
});

it('walks every page of orders with autoPaging, keeping the filters', function () {
    Http::fake(['*/orders*' => Http::sequence()
        ->push(['object' => 'list', 'data' => [orderResponse(['token' => 'ord_1']), orderResponse(['token' => 'ord_2'])], 'has_more' => true])
        ->push(['object' => 'list', 'data' => [orderResponse(['token' => 'ord_3'])], 'has_more' => false]),
    ]);

    $tokens = DimePay::orders()->list(['currency' => 'JMD', 'limit' => 2])
        ->autoPaging()
        ->map(fn (OrderResponseData $order) => $order->token)
        ->all();

    expect($tokens)->toBe(['ord_1', 'ord_2', 'ord_3']);
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/orders?currency=JMD&limit=2&starting_after=ord_2'));
});

it('throws DimePayAuthException on 401', function () {
    Http::fake(['*/orders' => Http::response(...apiError(401, 'invalid_request_error', 'unauthorized', 'Bad key.'))]);

    expect(fn () => DimePay::orders()->create(makeOrderData()))->toThrow(DimePayAuthException::class);
});

it('throws DimePayNotFoundException for an unknown token', function () {
    Http::fake(['*/orders/*' => Http::response(...apiError(404, 'invalid_request_error', 'resource_missing', 'No such order.'))]);

    expect(fn () => DimePay::orders()->find('ord_missing'))->toThrow(DimePayNotFoundException::class);
});

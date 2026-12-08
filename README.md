# DimePay Laravel SDK

[![Latest Version on Packagist](https://img.shields.io/packagist/v/osoobe/dimepay-laravel-sdk.svg?style=flat-square)](https://packagist.org/packages/osoobe/dimepay-laravel-sdk)
[![Tests](https://img.shields.io/github/actions/workflow/status/osoobe/dimepay-laravel-sdk/tests.yml?label=tests&style=flat-square)](https://github.com/osoobe/dimepay-laravel-sdk/actions)
[![PHP Version](https://img.shields.io/badge/php-%5E8.2-blue.svg?style=flat-square)](https://www.php.net/)
[![Laravel](https://img.shields.io/badge/laravel-12%20%7C%2013-red.svg?style=flat-square)](https://laravel.com)

[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg?style=flat-square)](LICENSE.md)

A first-class Laravel SDK for the [DimePay](https://docs.dimepay.net) payment gateway, on DimePay API v2. Handles orders, hosted payments, card tokenization, sale/auth/increment/capture/void/refund, transactions, Dime Bridge, recurring subscriptions, signed webhooks, and multi-tenant credentials.

---

## Table of Contents

- [Requirements](#requirements)
- [Before You Start](#before-you-start)
- [Installation](#installation)
- [Environment Variables](#environment-variables)
- [Database Setup](#database-setup)
- [CSRF Setup](#csrf-setup)
- [Registering Your Webhook Endpoint](#registering-your-webhook-endpoint)
- [Configuration Reference](#configuration-reference)
- [How It Works](#how-it-works)
- [Usage](#usage)
  - [Orders](#orders)
  - [Payments — Hosted Page](#payments--hosted-page)
  - [Payments — Sale / Auth / Increment / Capture / Void / Refund](#payments--sale--auth--increment--capture--void--refund)
  - [Transactions](#transactions)
  - [Card Tokenization](#card-tokenization)
  - [Dime Bridge](#dime-bridge)
  - [Recurring / Subscriptions](#recurring--subscriptions)
  - [Dime Web SDK](#dime-web-sdk)
- [Card payments guide](docs/CARD-PAYMENTS.md): orders, saved cards, refunds, chargebacks and webhooks together
- [Webhooks](#webhooks)
- [Events Reference](#events-reference)
- [Exception Handling](#exception-handling)
- [Facade & Dependency Injection](#facade--dependency-injection)
- [Multi-tenant / White-label](#multi-tenant--white-label)
- [Extending the Package](#extending-the-package)
- [Testing Your App](#testing-your-app)
- [Sandbox Credentials](#sandbox-credentials)
- [FAQ](#faq)
- [Changelog](#changelog)
- [License](#license)

---

## Requirements

| Dependency | Version |
|---|---|
| PHP | ^8.2 (Laravel 13 needs ^8.3) |
| Laravel | ^12.0 \| ^13.0 (Laravel 10 and 11: use 1.x) |
| DimePay Account | [Sign up at dimepay.net](https://dimepay.net) |

---

## Before You Start

Before installing, you need:

1. **A DimePay account** — [Sign up here](https://dimepay.net)
2. **An API key** — In your DimePay dashboard, create a key. It has two halves:
   - client key `ck_…`: sent as the `X-Dime-Client` header
   - secret key `sk_…`: sent as `Authorization: Bearer`, **server-side only**

   Sandbox and production keys are separate, and a key works only in the environment that issued it. If you use a restricted key, give it `write` on the `payment` scope (`write` includes `read`). Without it, every call fails with `403 insufficient_scope`.
3. **A public HTTPS URL for webhooks** — DimePay POSTs signed payment events to it (e.g. `https://yourapp.com/dimepay/webhook`).

> **Never expose your secret key in frontend code, mobile apps, or version control.** If it may have leaked, roll the key in the DimePay dashboard.

---

## Installation

```bash
composer require osoobe/dimepay-laravel-sdk
```

The package auto-discovers itself. No manual provider registration needed.

Run the install command:

```bash
php artisan dimepay:install
```

This publishes:
- `config/dimepay.php` — main SDK config
- the `webhook_calls` migration, used to store and queue incoming webhooks

---

## Environment Variables

Add these to your `.env` file:

```env
# ─── Required ────────────────────────────────────────────────
DIMEPAY_ENV=sandbox                          # 'sandbox' or 'production'
DIMEPAY_CLIENT_KEY=ck_your_client_key        # from DimePay dashboard
DIMEPAY_SECRET_KEY=sk_your_secret_key        # from DimePay dashboard — KEEP PRIVATE
DIMEPAY_WEBHOOK_SECRET=whsec_...             # printed by dimepay:webhook:register

# ─── Optional — only needed if you want to override defaults ─
DIMEPAY_PRODUCTION_URL=https://api.dimepay.app/dapi/v2
DIMEPAY_SANDBOX_URL=https://sandbox.api.dimepay.app/dapi/v2
DIMEPAY_TIMEOUT=30
DIMEPAY_RETRIES=2
DIMEPAY_RETRY_DELAY=500
DIMEPAY_LOGGING=true
DIMEPAY_LOG_CHANNEL=stack
DIMEPAY_LOG_LEVEL=debug
DIMEPAY_ROUTES_ENABLED=true
DIMEPAY_ROUTES_PREFIX=dimepay
DIMEPAY_WEBHOOK_PREVIOUS_SECRET=             # only while rotating the secret
```

Check them with:

```bash
php artisan dimepay:ping
```

It confirms that DimePay is reachable, then that it accepts your keys. If DimePay rejects them, it says whether
the pair doesn't match or belongs to the other environment (401), or lacks the `payment` scope (403).
In code, `DimePay::ping()` checks only that the API is reachable (it sends no keys), e.g. for a health check.

---

## Database Setup

The SDK uses `spatie/laravel-webhook-client` to receive and queue incoming webhooks. This requires one database table.

Run the migrations:

```bash
php artisan migrate
```

This creates the `webhook_calls` table which stores every incoming webhook from DimePay for reliable queued processing.

> If you don't plan to receive webhooks, you can skip this step and set `DIMEPAY_ROUTES_ENABLED=false` in your `.env`. Webhooks are how you learn that a hosted-page payment succeeded, so most apps need them.

---

## CSRF Setup

The webhook route uses the `api` middleware group by default, which has no CSRF check, so there is nothing to do. Only if you changed `routes.middleware` to include `web` do you need to exclude the route, in `bootstrap/app.php`:

```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->validateCsrfTokens(except: [
        'dimepay/webhook',
        // or use your custom prefix if you changed DIMEPAY_ROUTES_PREFIX
    ]);
})
```

For older Laravel (pre-11), add to `app/Http/Middleware/VerifyCsrfToken.php`:

```php
protected $except = [
    'dimepay/webhook',
];
```

---

## Registering Your Webhook Endpoint

DimePay sends signed webhooks to URLs you register through the API. The package configures its own `/dimepay/webhook` route, so you do **not** need to edit `config/webhook-client.php`.

```bash
php artisan dimepay:webhook:register
# or pick a URL and event types explicitly:
php artisan dimepay:webhook:register https://yourapp.com/dimepay/webhook --event=payment.succeeded --event=payment.failed
```

The URL must be public `https://` (it defaults to your `APP_URL`). The command prints the endpoint's signing secret **once**. Put it in `.env`:

```dotenv
DIMEPAY_WEBHOOK_SECRET=whsec_...
```

Until it is set, every delivery is rejected. DimePay retries for about 3 days, so nothing is lost while you set it.

---

## Configuration Reference

All options in `config/dimepay.php`:

```php
return [
    // 'sandbox' or 'production'
    'environment' => env('DIMEPAY_ENV', 'sandbox'),

    // Sent as the X-Dime-Client header
    'client_key' => env('DIMEPAY_CLIENT_KEY'),

    // Sent as Authorization: Bearer — server-side only, NEVER expose this
    'secret_key' => env('DIMEPAY_SECRET_KEY'),

    // DimePay API v2. Override if needed (e.g. proxies)
    'base_urls' => [
        'production' => env('DIMEPAY_PRODUCTION_URL', 'https://api.dimepay.app/dapi/v2'),
        'sandbox'    => env('DIMEPAY_SANDBOX_URL', 'https://sandbox.api.dimepay.app/dapi/v2'),
    ],

    // The hosted page buyers pay on: {url}/e-order/{order token}, returned as paymentUrl
    'payment_page_urls' => [
        'production' => 'https://pay.dimepay.app',
        'sandbox'    => 'https://pay.sandbox.dimepay.app',
    ],

    // HTTP client options
    'timeout'     => 30,    // seconds
    'retries'     => 2,     // GETs and Idempotency-Key requests only; never charges or refunds
    'retry_delay' => 500,   // milliseconds between retries

    // Log all API responses (secrets and card fields redacted)
    'logging' => [
        'enabled' => env('DIMEPAY_LOGGING', true),
        'channel' => env('DIMEPAY_LOG_CHANNEL', 'stack'),
        'level'   => env('DIMEPAY_LOG_LEVEL', 'debug'),
    ],

    // Built-in webhook/callback routes
    'routes' => [
        'enabled'    => env('DIMEPAY_ROUTES_ENABLED', true),
        'prefix'     => env('DIMEPAY_ROUTES_PREFIX', 'dimepay'),
        'middleware' => ['api'],
    ],

    // Webhook signature verification (fails closed: no secret = every delivery rejected)
    'webhook' => [
        'secret'          => env('DIMEPAY_WEBHOOK_SECRET'),          // whsec_… from dimepay:webhook:register
        'previous_secret' => env('DIMEPAY_WEBHOOK_PREVIOUS_SECRET'), // old secret, only while rotating
    ],

    // Only for DimePay::jwt(), which signs order claims for the Dime Web SDK
    'jwt' => [
        'algorithm' => 'HS256',
        'ttl'       => 3600,
    ],
];
```

---

## How It Works

The SDK talks to [DimePay API v2](https://docs.dimepay.net/apis/v2/dime-v2):

```
Your app
  → builds a Data object (e.g. CreateOrderData)
  → SDK sends it as plain JSON, with X-Dime-Client + Authorization: Bearer
  → DimePay returns the resource, or { "error": { type, code, message, param } }
  → SDK hydrates a typed DTO, or throws a typed exception
  → SDK fires a Laravel event
```

Later, DimePay POSTs **signed webhook events** (`payment.succeeded`, `refund.processed`, …) to your registered endpoint. The SDK verifies, de-duplicates and queues them (see [Webhooks](#webhooks)).

**Nothing that moves money is retried automatically.** Orders, hosted pages, sales, auths and refunds are not idempotent at DimePay: a retry after a timeout can charge twice. Only `GET` requests and requests carrying an `Idempotency-Key` are retried.

Every object is identified by its **token** (`ord_…`, `txn_…`, `crd_…`). Store tokens as opaque strings.

---

## Usage

> **Putting it together:** [docs/CARD-PAYMENTS.md](docs/CARD-PAYMENTS.md) shows how orders, saved cards, sales and
> holds, refunds, chargebacks and webhooks combine in a real app: what to store, one webhook listener for every card
> event, and what to do when a charge times out.

Amounts are decimal numbers in the currency's major unit: `1100` JMD, `11.50` USD. Supported currencies: USD, JMD, GBP, EUR, TTD, BBD, XCD, GYD, SRD.

### Orders

An order is a purchase the buyer pays on DimePay's hosted page. Create it, then redirect the buyer to `paymentUrl`.

```php
use Illuminate\Support\Str;
use Osoobe\DimePay\Data\Orders\CreateOrderData;
use Osoobe\DimePay\Data\Orders\OrderItemData;
use Osoobe\DimePay\Facades\DimePay;

$order = DimePay::orders()->create(new CreateOrderData(
    id: (string) Str::uuid(),             // your id for the order: must be a UUID, new for every order
    total: 5000,                          // what to charge; min 200 JMD / 1 USD
    subtotal: 5000,
    currency: 'JMD',
    email: 'customer@example.com',
    referenceTransactionId: 'INV-1024',   // your reconciliation reference
    items: [
        new OrderItemData(name: 'Product Name', price: 5000, quantity: 1, id: 'prod-1', sku: 'SKU-001'),
        // or as an array: ['name' => 'Product Name', 'price' => 5000, 'quantity' => 1]
    ],
    redirectUrl: 'https://yourapp.com/order/success',
    metadata: ['cart_id' => $cart->id],  // returned on every order response
));

$order->token;       // ord_… — save it
return redirect($order->paymentUrl);   // https://pay.dimepay.app/e-order/ord_…
```

The payment result arrives as a `payment.succeeded` or `payment.failed` [webhook](#webhooks) whose payload names the order. v2 has no per-order webhook URL: events go to the endpoint you registered.

**Fields of `CreateOrderData`:**

| Field | Required | Description |
|---|---|---|
| `id` | yes | Your id for the order. **Must be a UUID.** DimePay doesn't reject a repeated id, so generate a new one per order. Returned as `reference`. |
| `total`, `subtotal` | yes | `total` is what's charged. DimePay doesn't check it against subtotal + tax + shipping − discount. |
| `currency`, `email` | yes | |
| `referenceTransactionId` | yes | Your reference. Stored, but not returned or filterable. |
| `tax`, `shipping`, `discount` | | Default `0` |
| `items` | | `OrderItemData` (or arrays): `name`, `price`, `quantity`, `id`, `sku`, `shortDescription`, `imageUrl` |
| `billingPerson`, `shippingPerson` | | `PersonData` (or arrays): `name`, `email`, `phone`, `street`, `city`, `stateOrProvinceName`, `postalCode`, `countryName`, `countryCode` |
| `description`, `orderComments` | | `orderComments` becomes the order's notes |
| `redirectUrl` | | Where the buyer lands after paying |
| `checkoutUrl` | | Your cart URL, echoed back. **Not** the payment page |
| `metadata` | | Your own key-value data |
| `tokenize` | | Save the card for later charges |
| `sendReceiptEmail` | | Have DimePay email the buyer a receipt |
| `isSubscription`, `subscriptionInstructions` | | See [Recurring](#recurring--subscriptions) |
| `bridge` | | See [Dime Bridge](#dime-bridge) |
| `settlementCountry`, `merchantDescriptorOverride` | | Processing country; statement name |

**Retrieve and list:**

```php
$order = DimePay::orders()->find('ord_20261027_V1StGXR');  // takes the token, not your id
$order->status;     // PENDING, COMPLETE, FAILED or CANCELLED
$order->lineItems;  // LineItemData[]

$page = DimePay::orders()->list(['currency' => 'JMD', 'limit' => 50]);
foreach ($page as $order) { /* OrderResponseData */ }
$next = $page->nextPage(); // the next 50, same filters; null on the last page

// Or every order, as a LazyCollection. Each page is fetched only when iteration reaches it:
DimePay::orders()->list(['currency' => 'JMD'])->autoPaging()->each(function ($order) { /* … */ });
```

`list()` filters: `limit` (1–100), `starting_after`, `ending_before`, `origin_id`, `currency`, `customer_name`, `include_bridged`.

Every list in the SDK returns a `CursorPage` that works this way. `nextPage()` and `autoPaging()` walk forward
(`starting_after`); on a list requested with `ending_before` they throw a `LogicException`.

> **Order creation is never retried.** If `create()` times out, check `orders()->list(['origin_id' => $data->id])` before creating it again.

---

### Payments — Hosted Page

`payments()->hostedPage()` takes the same `CreateOrderData` as `orders()->create()` and creates the same order. It returns a shorter object: `token`, `currency`, `checkoutUrl`, `createdAt` and `paymentUrl`.

```php
$page = DimePay::payments()->hostedPage($orderData);

return redirect($page->paymentUrl);
```

The buyer pays on DimePay's page (card form, 3-D Secure). Then DimePay:
1. Redirects them to your `redirectUrl` with `?status=…&order_id=…&origin_id=…&transaction_id=…`. The redirect isn't
   signed, so confirm with `orders()->find()` or the webhook. (In sandbox, `transaction_id` holds the order token.)
2. Sends `payment.succeeded` or `payment.failed` to your registered webhook endpoint

---

### Payments — Sale / Auth / Increment / Capture / Void / Refund

These charge a **stored card token** (`crd_…`) with the buyer not present. Get one through [Card Tokenization](#card-tokenization) first.

#### Sale (charge immediately)

```php
use Osoobe\DimePay\Data\Payments\DirectPaymentData;

$payment = DimePay::payments()->sale(new DirectPaymentData(
    id: (string) Str::uuid(),            // your id for the order this charge creates
    cardToken: 'crd_xxxxxxxxxxxx',      // the stored card token
    total: 5000,
    subtotal: 5000,
    currency: 'JMD',
    email: 'customer@example.com',
    ipAddress: request()->ip(),          // required by the processor for risk scoring
    referenceTransactionId: 'INV-1024',
    tax: 0,
));

$payment->token;   // txn_… — save it for capture/void/refund
$payment->status;  // COMPLETE
```

A declined card throws `DimePayCardException`. Its message is safe to show the buyer. Sale and auth have no minimum amount.

#### Auth, increment, capture, void

```php
$auth = DimePay::payments()->authorize($chargeData);   // status AUTHORISED: funds held

DimePay::payments()->increment($auth->token, 500);     // hold 500 more (the amount to add, not the new total)
DimePay::payments()->capture($auth->token);            // take the full held amount (partial capture isn't supported)
DimePay::payments()->void($auth->token);               // or release the hold instead
```

Only an `AUTHORISED` transaction can be raised, captured or voided. A sale or a captured auth can't be voided: refund it.

#### Refund

```php
$refund = DimePay::payments()->refund($payment->token);          // everything not yet refunded
$refund = DimePay::payments()->refund($payment->token, 1250.50); // partial; repeat until fully refunded

$refund->token;                   // a new transaction, status REFUND or PARTIAL_REFUND
$refund->referenceTransactionId;  // the original payment's token
```

Right after a sale, a refund can throw `DimePayValidationException` (400, "ledger is not found") until DimePay has
booked the sale: under 30 seconds in sandbox. Nothing was refunded, so it is safe to try again a little later.

> **Unknown outcomes.** A `DimePayServerException` from `sale()`, `authorize()` or `refund()` means the processor didn't answer, so the money may or may not have moved. The SDK never retries these. Check before trying again:
> `DimePay::transactions()->list(['order_id' => $chargeData->id])`.

---

### Transactions

```php
$transaction = DimePay::transactions()->find('txn_20261027_PBFpP02');
$transaction->finalAmount;  // settled amount, after fees
$transaction->refunded;

$page = DimePay::transactions()->list(['order_id' => $yourOrderId, 'status' => 'COMPLETE']);
```

`list()` filters: `limit`, `starting_after`, `ending_before`, `status`, `entity_type`, `currency`, `subscription`, `order_id` (your order id), `customer_name`, `card_scheme`, `last_four_digits`, `include_bridged`. An unknown filter value throws `DimePayValidationException`.

---

### Card Tokenization

Store a customer's card so you can charge it later without the customer present. The customer enters the card on DimePay's page, so you never handle card numbers.

**Step 1 — Open a tokenization request and send the customer to it:**

```php
use Osoobe\DimePay\Data\Cards\CardRequestData;

$request = DimePay::cards()->requestToken(new CardRequestData(
    webhookUrl: 'https://yourapp.com/hooks/dimepay-card',  // required by DimePay
    id: $customer->id,                                     // your reference, returned as referenceId
    currency: 'JMD',
    redirectUrl: 'https://yourapp.com/cards/added',
));

$request->token;   // the tokenization request's token: save it
return redirect($request->cardUrl);
```

**Step 2 — DimePay places a small verification charge** on the card (a random 0.30–0.99 USD, converted to the request's currency, not refunded).

**Step 3 — The customer reads the amount from their statement, and you submit it:**

```php
$card = DimePay::cards()->verify($request->token, 0.47);   // sandbox: always 65
```

A wrong amount throws `DimePayCardException` (`getParam()` is `value`). The third wrong amount closes the request; open a new one.

**Step 4 — Store the card token and charge it** as `cardToken` with `payments()->sale()` or `authorize()`:

```php
$card = DimePay::cards()->find($request->token);   // takes the request token, not the card token
$card->token;            // crd_… — the token to charge
$card->lastFourDigits;
```

Other calls, all taking the tokenization request's token:

```php
DimePay::cards()->findRequest($request->token);   // status: STARTED, VERIFICATION, SUCCESS or FAILED
DimePay::cards()->delete($request->token);        // the card token can no longer be charged; can't be undone
```

The outcome also arrives as signed webhook events at your registered endpoint: `card_request.succeeded` (`payload.card.token` is the card token), `card_request.failed`, and `card_request.card_deleted`. DimePay also POSTs to the request's `webhookUrl`, but that
POST is not signed with your webhook secret: don't act on it, and don't point it at `/dimepay/webhook`, which rejects
it with `403` (DimePay then keeps retrying). Give it a route that answers `204`.

---

### Dime Bridge

Dime Bridge takes a payment for one of your **linked merchants**. Add `bridge` to an order, hosted page or charge.

> **Requires Dime Bridge to be enabled on your DimePay account,** and a merchant that has linked to you. Without it, DimePay returns `403` (`DimePayAuthException`).

```php
use Osoobe\DimePay\Data\Shared\BridgePaymentData;

$order = DimePay::orders()->create(new CreateOrderData(
    // … the usual order fields …
    bridge: new BridgePaymentData(
        destination: 'brm_9CKxgfQk_jDKOHNVm_H8696T87_2alsOAP',  // the linked merchant's token
        fee: 10,  // what you keep; the linked merchant gets the rest
    ),
));
```

**Rules:**
- Send `fee` **or** `amount`, not both. `amount` (marketplace only) is exactly what the linked merchant receives.
- `merchantOfRecord`: `BridgePaymentData::MARKETPLACE` (the default: you're the merchant of record, pay DimePay's fee and carry chargebacks) or `BridgePaymentData::LINKED_MERCHANT` (the charge runs under the linked merchant's processor profile and descriptor).
- `destination` must be one of your linked merchants, or DimePay returns `404` (`DimePayNotFoundException`).
- The order's `bridge` array has the breakdown: `linked_amount`, `marketplace_net`, `dime_fee`, …

**Partial refunds** can say who funds them:

```php
use Osoobe\DimePay\Data\Payments\BridgeRefundOptionsData;

DimePay::payments()->refund($payment->token, 500, new BridgeRefundOptionsData(
    refundFromLinkedAccount: true,  // the linked merchant funds it, up to what it received
    refundBridgeFee: true,          // and you give back your share
));
```

> v1's multi-merchant `split` is gone in v2. One payment goes to one linked merchant.

---

### Recurring / Subscriptions

Create a subscription with `isSubscription: true`, `tokenize: true` (the card must be stored for later cycles), `subscriptionInstructions`, and a `billingPerson` or `shippingPerson` (the customer to bill).

```php
use Osoobe\DimePay\Data\Orders\SubscriptionInstructionsData;
use Osoobe\DimePay\Data\Shared\PersonData;

$order = DimePay::orders()->create(new CreateOrderData(
    id: (string) Str::uuid(),
    total: 49,
    subtotal: 49,
    currency: 'USD',
    email: 'subscriber@example.com',
    referenceTransactionId: 'SUB-1024',
    items: [new OrderItemData(name: 'Basic Plan — Monthly', price: 49)],
    billingPerson: new PersonData(name: 'Pam Beesly', email: 'subscriber@example.com'),
    isSubscription: true,
    tokenize: true,
    subscriptionInstructions: new SubscriptionInstructionsData(
        recurringFrequency: 'MONTHLY',   // WEEKLY, MONTHLY or YEARLY (no daily billing)
        billingCycles: 12,               // total charges including this one; null = until cancelled
        // recurringEndDate: '2027-08-26T00:00:00.000Z',
    ),
));

return redirect($order->paymentUrl);
```

`$order->subscription` (`OrderSubscriptionData`) has `frequency`, `billingCycles` (remaining) and `endType` (`CANCEL` or `CYCLE`).

Webhook events to listen for (see [Webhooks](#webhooks)):
- `subscription.created`: the first payment succeeded and the subscription was set up
- `subscription.renewed`: a renewal charge succeeded (`payload.invoice` is the invoice it paid)
- `subscription.past_due`: a renewal charge failed
- `subscription.paused` / `subscription.resumed` / `subscription.cancelled`

---

### Dime Web SDK

The Dime Web SDK 2.x runs the payment page in the buyer's browser. Your server signs the order claims with your secret key, and the page sends them as `data`. Sign them with:

```php
$data = DimePay::jwt()->sign($orderClaims);   // HS256 with your secret key, with iat/exp added
```

API calls themselves are not signed. `jwt()` exists only for the Web SDK.

---

## Webhooks

DimePay API v2 POSTs signed events to `POST /dimepay/webhook`. For every delivery the SDK:

1. **Verifies the signature.** `X-Dime-Signature: v1=<hex>` must equal the HMAC-SHA256 of the raw body keyed with your signing secret (constant-time compare). Anything else is rejected with `403` and a warning in the log, and so is every delivery while no secret is configured. DimePay retries rejected deliveries for about 3 days, so fixing the secret recovers them.
2. **Drops duplicates.** DimePay re-sends an event when your response is late and when you replay it, and every copy has the same `event_id`. Duplicates are acknowledged but not processed twice. If an earlier copy *failed* to process, a replay is processed again.
3. **Stores and queues it** (`webhook_calls` table), replying `200` immediately. DimePay requires a 2xx within 7 seconds.
4. **Fires Laravel events** from the queue job.

> **Events fire for what you create through API v2:** orders, hosted pages, `/payments/*` charges, tokenization requests, customers and invoices. That is everything this SDK creates. Orders taken through other channels (v1, payment links, the storefront) produce no events here.

**Setup checklist:**
- [ ] `php artisan dimepay:install`, then `php artisan migrate` (creates `webhook_calls`)
- [ ] `php artisan dimepay:ping` passes: DimePay is reachable and accepts your keys
- [ ] `php artisan dimepay:webhook:register`, with the printed secret in `DIMEPAY_WEBHOOK_SECRET`
- [ ] A queue worker running: `php artisan queue:work`

### Listening for events

Every event fires `DimePayWebhookReceived`, plus a per-type event named `dimepay-webhooks::<event_type>`:

```php
use Illuminate\Support\Facades\Event;
use Osoobe\DimePay\Enums\WebhookEventType;
use Osoobe\DimePay\Events\DimePayWebhookReceived;
use Osoobe\DimePay\Webhooks\DimePayWebhook;

// One event type
Event::listen('dimepay-webhooks::payment.succeeded', function (DimePayWebhook $webhook) {
    $transactionToken = $webhook->resourceId;            // txn_…
    $amount = $webhook->get('transaction.amount');       // dot-notation into payload
});

// A whole family (wildcard listeners receive the event name and an array of arguments)
Event::listen('dimepay-webhooks::chargeback.*', function (string $event, array $args) {
    [$webhook] = $args;
});

// Everything
Event::listen(DimePayWebhookReceived::class, function (DimePayWebhookReceived $event) {
    match ($event->webhook->eventType()) {
        WebhookEventType::PaymentSucceeded => /* … */ null,
        WebhookEventType::RefundProcessed  => /* … */ null,
        default => null, // ignore types you don't handle: DimePay may add new ones
    };
});
```

`DimePayWebhook` exposes `eventId`, `type`, `occurredAt` (Carbon), `ownerId` (your merchant token), `resourceType`, `resourceId`, `payload`, `raw` (the whole body), `attempt` (1–9), and the helpers `eventType()`, `is(...)`, `get('dot.path')` and `isRetry()`. `WebhookEventType` lists all 46 documented types (payments, refunds, chargebacks, card tokenization, subscriptions, customers, invoices, bank transfers and accounts, Dime Bridge).

**Handling rules from DimePay:** events can arrive **out of order**, so read current state from the API by `resourceId` rather than trusting arrival order. Make handlers idempotent anyway. Treat an unknown `event_type` as something to ignore.

### Rotating the signing secret

```php
$endpoint = DimePay::webhooks()->rotateSecret('hep_…');
$endpoint->signingSecret; // the new secret, shown only this once
```

DimePay signs with the new secret immediately. To rotate without rejecting deliveries:
set `DIMEPAY_WEBHOOK_PREVIOUS_SECRET` to the old secret and `DIMEPAY_WEBHOOK_SECRET` to the new one, deploy, then clear the previous secret.

### Managing endpoints and replaying events

```php
use Osoobe\DimePay\Data\Webhooks\CreateWebhookEndpointData;
use Osoobe\DimePay\Data\Webhooks\UpdateWebhookEndpointData;

$webhooks = DimePay::webhooks();

$endpoint = $webhooks->createEndpoint(new CreateWebhookEndpointData(
    url: 'https://yourapp.com/dimepay/webhook',
    enabledEvents: [WebhookEventType::PaymentSucceeded, WebhookEventType::PaymentFailed], // omit for all
));
$endpoint->signingSecret; // store it now

$webhooks->listEndpoints();
$webhooks->updateEndpoint('hep_…', new UpdateWebhookEndpointData(isActive: false)); // pause
$webhooks->deleteEndpoint('hep_…');
$webhooks->eventTypes();                                                        // live list of types

// The event log doubles as an audit trail, with every delivery attempt:
$page = $webhooks->listEvents(WebhookEventType::PaymentFailed, limit: 50);
foreach ($page as $event) {
    $event->deliveries[0]->status; // PENDING | DELIVERED | FAILED
}
$next = $page->nextPage(); // same filters; null on the last page

$webhooks->replayEvent('whe_…'); // re-send after fixing your handler (takes the whe_ token, not evt_)
```

Webhook endpoint secrets are never written to the SDK's logs, and `WebhookEndpointData::toArray()` / `toJson()` leave them out.

### Multi-tenant apps

If each tenant registers its own endpoint, bind a resolver that returns **only that tenant's** secrets. The body's `owner_id` (merchant token) is safe to look up by, because the body must still verify against that tenant's secret:

```php
use Illuminate\Http\Request;
use Osoobe\DimePay\Contracts\WebhookSecretResolver;

class TenantWebhookSecretResolver implements WebhookSecretResolver
{
    public function secrets(Request $request): array
    {
        $tenant = Tenant::where('dimepay_merchant', $request->json('owner_id'))->first();

        return array_filter([$tenant?->dimepay_webhook_secret, $tenant?->dimepay_webhook_previous_secret]);
    }
}

// AppServiceProvider::register()
$this->app->bind(WebhookSecretResolver::class, TenantWebhookSecretResolver::class);
```

### Testing your handlers

Sign fixtures the same way DimePay does:

```php
use Osoobe\DimePay\Webhooks\WebhookSignature;

$body = json_encode(['event_id' => 'evt_test', 'event_type' => 'payment.succeeded', 'payload' => [/* … */]]);

$this->call('POST', '/dimepay/webhook', [], [], [], [
    'CONTENT_TYPE' => 'application/json',
    'HTTP_X_DIME_SIGNATURE' => WebhookSignature::sign($body, config('dimepay.webhook.secret')),
], $body)->assertOk();
```

---

## Events Reference

All events fire from service methods — not controllers — so they fire whether you use the built-in routes or call services directly. They fire only on success: a declined charge throws instead.

| Event | Fired When | Properties |
|---|---|---|
| `OrderCreated` | Order created via `orders()->create()` | `$request` (CreateOrderData), `$response` (OrderResponseData) |
| `HostedPaymentPageCreated` | Hosted page created | `$request`, `$response` (HostedPageResponseData) |
| `PaymentAuthorized` | Payment authorized | `$request` (DirectPaymentData), `$response` (PaymentResponseData) |
| `PaymentSaleProcessed` | Sale completed | `$request`, `$response` |
| `PaymentIncremented` | Authorization raised | `$transactionId`, `$amount` (added), `$response` |
| `PaymentCaptured` | Payment captured | `$transactionId`, `$response` |
| `PaymentVoided` | Payment voided | `$transactionId`, `$response` |
| `PaymentRefunded` | Payment refunded | `$transactionId` (original), `$response` (the refund transaction), `$amount` (null = full) |
| `CardTokenRequested` | Tokenization request opened | `$request` (CardRequestData), `$response` (CardRequestResponseData) |
| `CardVerified` | Verification amount accepted | `$cardRequestToken`, `$card` (CardData) |
| `CardDeleted` | Stored card deleted | `$cardRequestToken` |
| `DimePayWebhookReceived` | Verified, de-duplicated webhook processed | `$webhook` (DimePayWebhook), `$type`, `$payload` (full body) |
| `dimepay-webhooks::<event_type>` | Same, per event type (wildcards supported) | `DimePayWebhook` |
| `DimePayRequestFailed` | Any API request fails (secrets/card data redacted) | `$endpoint`, `$payload`, `$exception` |

---

## Exception Handling

All DimePay API errors are normalized into typed exceptions.

```php
use Osoobe\DimePay\Exceptions\DimePayAuthException;
use Osoobe\DimePay\Exceptions\DimePayCardException;
use Osoobe\DimePay\Exceptions\DimePayException;
use Osoobe\DimePay\Exceptions\DimePayNotFoundException;
use Osoobe\DimePay\Exceptions\DimePayServerException;
use Osoobe\DimePay\Exceptions\DimePayValidationException;

try {
    $payment = DimePay::payments()->sale($data);
} catch (DimePayCardException $e) {
    // HTTP 402 — card declined (code card_declined). The message is safe to show the buyer.
    return back()->withErrors(['card' => $e->getMessage()]);
} catch (DimePayValidationException $e) {
    // HTTP 400 — bad request; getParam() names the offending field
    return back()->withErrors([$e->getParam() ?? 'payment' => $e->getMessage()]);
} catch (DimePayAuthException $e) {
    // HTTP 401 — wrong key pair, or 403 — key lacks the permission (insufficient_scope)
} catch (DimePayNotFoundException $e) {
    // HTTP 404 — no such order/transaction/card for this merchant
    abort(404);
} catch (DimePayServerException $e) {
    // HTTP 5xx — for a sale/auth/refund the outcome is UNKNOWN. It was not retried.
    // Check transactions()->list(['order_id' => $data->id]) before trying again.
} catch (DimePayException $e) {
    // Anything else, e.g. 409 (a capture/void/increase is already running) or a connection failure
    logger()->error('DimePay error', [
        'status'  => $e->getStatus(),
        'type'    => $e->getErrorType(),
        'code'    => $e->getErrorCode(),
        'param'   => $e->getParam(),
        'message' => $e->getMessage(),
    ]);
}
```

Every exception carries `getStatus()`, `getErrorType()` (`invalid_request_error`, `card_error`, `idempotency_error` or `api_error`), `getErrorCode()` (e.g. `card_declined`, `parameter_missing`), `getParam()` and `getMessage()`.

**Retries:** only `GET` requests, and requests sent with an `Idempotency-Key`, are retried automatically. DimePay documents `POST /orders`, `/payments/sale`, `/payments/auth`, `/payments/hosted-page` and `PUT /payments/refund` as not idempotent, so retrying them after a timeout could charge twice. Before retrying one yourself, check whether the first attempt went through.

---

## Facade & Dependency Injection

**Via Facade:**

```php
use Osoobe\DimePay\Facades\DimePay;

DimePay::orders()        // → OrderServiceInterface
DimePay::payments()      // → PaymentServiceInterface
DimePay::cards()         // → CardServiceInterface
DimePay::transactions()  // → TransactionServiceInterface
DimePay::webhooks()      // → WebhookServiceInterface
DimePay::jwt()           // → JwtSigner (Dime Web SDK claims only)
DimePay::ping()          // → ['status' => 'ok', 'version' => 'v2'] (no keys sent)
```

**Via Dependency Injection:**

```php
use Osoobe\DimePay\Contracts\OrderServiceInterface;
use Osoobe\DimePay\Contracts\PaymentServiceInterface;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly OrderServiceInterface $orders,
        private readonly PaymentServiceInterface $payments,
    ) {}

    public function checkout(Request $request)
    {
        $page = $this->payments->hostedPage($orderData);
        return redirect($page->paymentUrl);
    }
}
```

---

## Multi-tenant / White-label

If you have multiple tenants with different DimePay credentials, use `withConfig()`:

```php
$payment = DimePay::withConfig([
    'client_key'  => $tenant->dimepay_client_key,
    'secret_key'  => $tenant->dimepay_secret_key,
    'environment' => $tenant->dimepay_env,
])->payments()->sale($data);
```

This returns a new manager instance with overridden config — the original singleton is unaffected. Safe to use in multi-tenant apps where each request may use different credentials.

---

## Extending the Package

### Override a service

Bind your own implementation in a service provider:

```php
use Osoobe\DimePay\Contracts\OrderServiceInterface;
use App\Services\MyOrderService;

// In AppServiceProvider::register()
$this->app->bind(OrderServiceInterface::class, MyOrderService::class);
```

Extend the base class:

```php
use Osoobe\DimePay\Data\Orders\CreateOrderData;
use Osoobe\DimePay\Data\Orders\OrderResponseData;
use Osoobe\DimePay\Services\OrderService;

class MyOrderService extends OrderService
{
    public function create(CreateOrderData $data): OrderResponseData
    {
        // your logic before/after
        return parent::create($data);
    }
}
```

### Override controllers / routes

Set `DIMEPAY_ROUTES_ENABLED=false` and register your own routes. To keep the signed webhook handling, point your route at the package's `Osoobe\DimePay\Http\Controllers\WebhookController`.

### Override webhook profile

Filter which webhook types get stored and processed. Extend the package's profile so de-duplication keeps working:

```php
use Illuminate\Http\Request;
use Osoobe\DimePay\Webhooks\DimePayWebhookProfile;

class MyWebhookProfile extends DimePayWebhookProfile
{
    public function shouldProcess(Request $request): bool
    {
        return in_array($request->json('event_type'), ['payment.succeeded', 'card_request.succeeded'], true)
            && parent::shouldProcess($request);
    }
}

// AppServiceProvider::register()
$this->app->bind(DimePayWebhookProfile::class, MyWebhookProfile::class);
```

Deliveries you filter out are still acknowledged with `200`, so DimePay does not retry them.

---

## Testing Your App

Use `Http::fake()` to mock DimePay responses in your tests without hitting the real API:

```php
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Osoobe\DimePay\Data\Orders\CreateOrderData;
use Osoobe\DimePay\Facades\DimePay;

Http::fake([
    'sandbox.api.dimepay.app/dapi/v2/orders' => Http::response([
        'object' => 'order',
        'token'  => 'ord_test123',
        'status' => 'PENDING',
    ], 201),
    'sandbox.api.dimepay.app/dapi/v2/payments/sale' => Http::response([
        'error' => ['type' => 'card_error', 'code' => 'card_declined', 'message' => 'Your card was declined.'],
    ], 402),
]);

$order = DimePay::orders()->create(new CreateOrderData(
    id: (string) Str::uuid(),
    total: 5000,
    subtotal: 5000,
    currency: 'JMD',
    email: 'test@example.com',
    referenceTransactionId: 'REF-TEST',
));

expect($order->paymentUrl)->toBe('https://pay.sandbox.dimepay.app/e-order/ord_test123');

Http::assertSent(fn ($request) => $request['referenceTransactionId'] === 'REF-TEST');
```

To test your webhook handlers, see [Testing your handlers](#testing-your-handlers).

---

## Sandbox Credentials

Use these when `DIMEPAY_ENV=sandbox`:

**API Base URL:** `https://sandbox.api.dimepay.app/dapi/v2`
**Payment pages:** `https://pay.sandbox.dimepay.app/e-order/{token}`
**Card verification amount:** always `65` (`1.58`, `28` and `32.46` are also accepted)

**Test Cards:**

| Brand | Card Number | Expiry | CVV |
|---|---|---|---|
| Visa | `4111 1111 1111 1111` | `12/25` | `123` |
| Mastercard | `5555 5555 5555 4444` | `02/26` | `265` |
| Amex | `3782 822463 10005` | `03/26` | `7890` |
| Discover | `6445 6464 4564 4564` | `04/40` | `123` |
| UnionPay | `6279 8862 4809 4966` | `04/40` | `123` |

> **Note on card payments in sandbox:** You cannot pass raw card numbers to the Payments API. You must go through the card tokenization flow to get a `crd_…` token first, even in sandbox.

The package's own live test suite runs against the sandbox: `DIMEPAY_CLIENT_KEY=ck_… DIMEPAY_SECRET_KEY=sk_… vendor/bin/pest tests/Sandbox --group sandbox`.

---

## FAQ

**Q: Do I need to sign JWTs?**
No. API v2 requests are plain JSON authenticated with your key pair. You only need `DimePay::jwt()->sign([...])` to sign order claims for the [Dime Web SDK](#dime-web-sdk).

**Q: Can I use this without the built-in routes?**
Yes. Set `DIMEPAY_ROUTES_ENABLED=false` and call services directly from your own controllers.

**Q: Can I process payments with raw card numbers?**
No. DimePay requires card tokenization first. All card payments use a `crd_xxx` token obtained through the hosted card form. This is a PCI compliance requirement.

**Q: What's the difference between `orders()->create()` and `payments()->hostedPage()`?**
They take the same `CreateOrderData` and create the same order. `orders()->create()` returns the full order; `payments()->hostedPage()` returns only what a redirect needs. Both give you `paymentUrl`.

**Q: Where's my webhook URL on the order?**
v2 orders have none. Register your endpoint once with `php artisan dimepay:webhook:register`, and every order's events go there.

**Q: Do I need a queue for webhooks?**
Yes, strongly recommended. Webhooks are processed via a queued job. Without a queue worker running, webhook processing will stall. Use `php artisan queue:work` locally or Supervisor/Horizon in production.

**Q: Does Dime Bridge work in sandbox?**
Dime Bridge must be enabled on your DimePay account, and you need a linked merchant. Contact support@dimepay.net to enable it.

**Q: How do I get a saved card token for testing auth/sale?**
Run the card tokenization flow: `cards()->requestToken()`, open the `cardUrl` in a browser and enter a test card, then `cards()->verify($token, 65)` and `cards()->find($token)->token`.

**Q: Is this an official DimePay package?**
No. This is a community SDK by Osoobe. For official support, contact support@dimepay.net.

---

## `php artisan about`

The SDK registers itself with Laravel's `about` command:

```bash
php artisan about
```

```
DimePay SDK
  Environment ........ sandbox
  Logging ............ enabled
  Version ............ 1.0.0
```

---

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

---

## License

MIT — see [LICENSE.md](LICENSE.md).

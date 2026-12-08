# Card payments with the DimePay Laravel SDK

How to take card payments with this SDK and keep your app's records right: orders and the hosted payment
page, saved cards, sales and holds, refunds, chargebacks, and the webhooks that tie them together.

This guide is about **combining** the pieces. For every field of every DTO, see the [README](../README.md).
It covers card payments only: bank transfers, the payment terminal and Dime Bridge payouts are not here.

## Contents

1. [The big picture](#1-the-big-picture)
2. [Identifiers to keep](#2-identifiers-to-keep)
3. [Set up](#3-set-up)
4. [Your tables and models](#4-your-tables-and-models)
5. [Webhooks: one listener for everything](#5-webhooks-one-listener-for-everything)
6. [Flow A: checkout on the hosted page](#6-flow-a-checkout-on-the-hosted-page)
7. [Flow B: save a card](#7-flow-b-save-a-card)
8. [Flow C: charge a saved card](#8-flow-c-charge-a-saved-card)
9. [Flow D: hold now, capture later](#9-flow-d-hold-now-capture-later)
10. [Refunds](#10-refunds)
11. [Chargebacks](#11-chargebacks)
12. [Subscriptions](#12-subscriptions)
13. [Errors and unknown outcomes](#13-errors-and-unknown-outcomes)
14. [Reconciliation and recovery](#14-reconciliation-and-recovery)
15. [Testing](#15-testing)
16. [Go-live checklist](#16-go-live-checklist)

---

## 1. The big picture

There are two ways to take a card payment:

| | Buyer present: hosted page | Buyer not present: saved card |
|---|---|---|
| How | The buyer pays on DimePay's page (`paymentUrl`), which handles the card form and 3-D Secure | You charge a card the customer saved earlier, with `payments()->sale()` or `authorize()` |
| You learn the result | From the `payment.succeeded` / `payment.failed` webhook | Right away, from the call (and again from the webhook) |
| Minimum amount | 200 JMD / 1 USD | None |
| SDK calls | `orders()->create()` or `payments()->hostedPage()` | `cards()->…` once, then `payments()->sale()` / `authorize()` per charge |

Everything after the money moves (refunds, chargebacks, settlement) works the same for both.

```
Hosted page   orders()->create() ─► buyer pays on paymentUrl ─► payment.succeeded | payment.failed | payment.abandoned

Save a card   cards()->requestToken() ─► customer enters card on cardUrl ─► cards()->verify(amount) ─► crd_… token
                                                                              └─► card_request.succeeded

Saved card    payments()->sale(crd_…)      ─► COMPLETE   ─► payment.succeeded
              payments()->authorize(crd_…) ─► AUTHORISED ─► payment.authorised
                    ├─ increment()  ─► payment.authorisation_incremented
                    ├─ capture()    ─► payment.succeeded
                    └─ void()       ─► payment.voided

Afterwards    payments()->refund(txn_…)    ─► refund.processed   (also for refunds made in the Dime dashboard)
              cardholder disputes          ─► chargeback.created ─► dispute or accept ─► chargeback.won | lost | accepted
              money reaches your wallet    ─► payment.settled
```

**Two kinds of events.** The SDK fires Laravel events such as `PaymentSaleProcessed` and `PaymentRefunded` when
*your code* makes a call that succeeds (see [Events Reference](../README.md#events-reference)). Webhooks come from
DimePay, and they also report what your code didn't do: a buyer paying on the hosted page, a refund made in the
Dime dashboard, a chargeback. Update your records from webhooks **and** from the results of your own calls, and make
both paths idempotent: whichever arrives first records the change, and the second changes nothing.

---

## 2. Identifiers to keep

| Identifier | Looks like | Comes from | Used for |
|---|---|---|---|
| Your id | a UUID you generate | You | `id` on `CreateOrderData` / `DirectPaymentData`. Comes back in payment webhooks as `transaction.order.origin_id`. Filter: `origin_id` (orders), `order_id` (transactions) |
| Order token | `ord_…` | `orders()->create()`, `hostedPage()`, `transaction.order.token` in webhooks | `orders()->find()`. Chargebacks name the order by it |
| Transaction token | `txn_…` | `sale()` / `authorize()` results, `transaction.token` in webhooks | `capture()`, `void()`, `increment()`, `refund()`, `transactions()->find()`. Refunds and chargebacks name the payment by it |
| Tokenization request token | `crq_…` | `cards()->requestToken()` | `cards()->findRequest()`, `verify()`, `find()`, `delete()`. The `resource_id` of `card_request.*` webhooks |
| Card token | `crd_…` | `cards()->verify()` / `find()`, `payload.card.token` in `card_request.succeeded` | `cardToken` on `DirectPaymentData` (sale and auth) |
| Chargeback token | `chb_…` | `chargeback.*` webhooks | Reading, disputing or accepting the chargeback |
| Event id | `evt_…` | Every webhook | De-duplication (the SDK does it for you) |
| Webhook event token | `whe_…` | `webhooks()->listEvents()` | `webhooks()->findEvent()`, `replayEvent()` |

Store tokens as opaque strings of up to 64 characters. Don't parse them: objects created before API v2 have tokens of
a different shape.

> **Save the `ord_…` and `txn_…` tokens on your record as soon as you have them.** Payment webhooks carry your own
> id, but refund and chargeback webhooks name the payment only by DimePay's tokens. Without them you can't match a
> refund or a chargeback to your record.

---

## 3. Set up

```bash
php artisan dimepay:install
php artisan migrate                  # creates webhook_calls
php artisan dimepay:ping             # DimePay is reachable and accepts your keys
php artisan dimepay:webhook:register https://your-public-host/dimepay/webhook
                                     # put the printed whsec_… in DIMEPAY_WEBHOOK_SECRET
php artisan queue:work               # webhooks are processed on the queue
```

- **The webhook URL must be public `https://`.** On your machine, use a tunnel (`herd share`, Expose, ngrok) and
  register its URL. When the tunnel URL changes, point the existing endpoint at the new URL instead of registering
  another one (each new endpoint receives every event, with its own secret):

  ```php
  use Osoobe\DimePay\Data\Webhooks\UpdateWebhookEndpointData;

  DimePay::webhooks()->updateEndpoint('hep_…', new UpdateWebhookEndpointData(url: 'https://new-tunnel/dimepay/webhook'));
  ```

- **Upgrading from SDK 1.x?** A published `config/dimepay.php` still points at `/dapi/v1`. Republish it with
  `php artisan vendor:publish --tag=dimepay-config --force`, or change `base_urls` to `…/dapi/v2`.

---

## 4. Your tables and models

The SDK doesn't create tables for your payments. The rest of this guide uses the ones below. Adapt the names, but
keep the idea: one row per attempt to take money, the DimePay tokens on it, and refunds and chargebacks in their
own tables.

```php
Schema::create('payments', function (Blueprint $table) {
    $table->uuid('id')->primary();                                      // the id you send to DimePay
    $table->foreignId('user_id')->nullable()->constrained();
    $table->string('kind');                                             // hosted, sale or auth
    $table->string('status')->default('pending');                       // pending, unknown, failed, abandoned, authorised, paid, voided
    $table->decimal('amount', 12, 2);
    $table->string('currency', 3);
    $table->decimal('refunded_amount', 12, 2)->default(0);
    $table->string('dimepay_order_token')->nullable()->index();         // ord_…
    $table->string('dimepay_transaction_token')->nullable()->unique();  // txn_… of the payment itself, not of its refunds
    $table->string('card_last_four', 4)->nullable();
    $table->string('failure_message')->nullable();
    $table->timestamp('paid_at')->nullable();
    $table->timestamp('settled_at')->nullable();
    $table->timestamps();
});

Schema::create('payment_refunds', function (Blueprint $table) {
    $table->id();
    $table->foreignUuid('payment_id')->constrained();
    $table->string('dimepay_token')->unique();                          // the refund's own txn_…
    $table->decimal('amount', 12, 2);
    $table->timestamps();
});

Schema::create('saved_cards', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->constrained();
    $table->string('card_request_token')->nullable()->unique();         // crq_…: verify, find, delete
    $table->string('card_token')->nullable();                           // crd_…: sale, authorize
    $table->string('status')->default('pending');                       // pending, active, failed, deleted
    $table->string('last_four', 4)->nullable();
    $table->string('scheme')->nullable();
    $table->string('expiry')->nullable();                               // MM/YY
    $table->ipAddress('ip_address')->nullable();                        // where the customer saved it from
    $table->timestamps();
});

Schema::create('chargebacks', function (Blueprint $table) {
    $table->id();
    $table->foreignUuid('payment_id')->nullable()->constrained();
    $table->string('dimepay_token')->unique();                          // chb_…
    $table->string('status');                                           // RECEIVED, UNDER_REVIEW, REPRESENTED, WON, LOST, ACCEPTED
    $table->string('reason_code')->nullable();
    $table->decimal('amount', 12, 2);
    $table->string('currency', 3);
    $table->timestamp('dispute_deadline')->nullable();
    $table->timestamps();
});
```

The models carry the rules that make every path safe to repeat. Every update to a payment goes through
`applyTransaction()`, `recordRefund()` or `raiseAmountTo()`. Each of them locks the row and changes it only when the
change moves the payment forward.

```php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Payment extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['paid_at' => 'datetime', 'settled_at' => 'datetime'];

    /**
     * Events arrive out of order and more than once, so a status only moves up this list.
     * A late payment.failed can't undo a capture; a later payment.succeeded beats an earlier failed attempt.
     */
    private const RANK = ['pending' => 0, 'unknown' => 0, 'failed' => 1, 'abandoned' => 1, 'authorised' => 2, 'paid' => 3, 'voided' => 3];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class);
    }

    public function chargebacks(): HasMany
    {
        return $this->hasMany(Chargeback::class);
    }

    /** Find the payment a refund or chargeback is about. Both name it by DimePay's tokens only. */
    public static function findByDimePayTokens(?string $transactionToken, ?string $orderToken = null): ?self
    {
        return ($transactionToken ? static::firstWhere('dimepay_transaction_token', $transactionToken) : null)
            ?? ($orderToken ? static::firstWhere('dimepay_order_token', $orderToken) : null);
    }

    /**
     * Apply a DimePay transaction status, from a call's result, a webhook or the API. Safe to repeat.
     */
    public function applyTransaction(?string $status, ?string $token, ?string $lastFour = null, ?string $orderToken = null): void
    {
        $new = match ($status) {
            'AUTHORISED' => 'authorised',
            'COMPLETE' => 'paid',
            'VOID' => 'voided',
            'FAILED' => 'failed',
            'ABANDONED' => 'abandoned',
            default => null, // PENDING; REFUND and PARTIAL_REFUND are refunds: see recordRefund()
        };

        $becamePaid = DB::transaction(function () use ($new, $token, $lastFour, $orderToken) {
            $payment = static::lockForUpdate()->findOrFail($this->getKey());
            $payment->dimepay_order_token ??= $orderToken;

            if ($new !== null && self::RANK[$new] > self::RANK[$payment->status]) {
                $payment->status = $new;

                if (in_array($new, ['authorised', 'paid'], true)) {
                    $payment->dimepay_transaction_token ??= $token; // what capture, void and refund take
                    $payment->card_last_four ??= $lastFour;
                }

                if ($new === 'paid') {
                    $payment->paid_at = now();
                }
            }

            $becamePaid = $payment->isDirty('status') && $payment->status === 'paid';
            $payment->save();

            return $becamePaid;
        });

        $this->refresh();

        if ($becamePaid) {
            // Runs once per payment, whichever path (call result, webhook, reconciliation) got here first.
            // FulfilOrder::dispatch($this);
        }
    }

    /** Record a refund, from refund()'s result or a refund.processed webhook. Safe to repeat. */
    public function recordRefund(string $refundToken, float $amount): void
    {
        DB::transaction(function () use ($refundToken, $amount) {
            $payment = static::lockForUpdate()->findOrFail($this->getKey());
            $payment->refunds()->firstOrCreate(['dimepay_token' => $refundToken], ['amount' => $amount]);
            $payment->update(['refunded_amount' => $payment->refunds()->sum('amount')]);
        });

        $this->refresh();
    }

    /** An authorization was raised. Increments can arrive out of order, so keep the largest total. */
    public function raiseAmountTo(float $total): void
    {
        DB::transaction(function () use ($total) {
            $payment = static::lockForUpdate()->findOrFail($this->getKey());

            if ($total > (float) $payment->amount) {
                $payment->update(['amount' => $total]);
            }
        });

        $this->refresh();
    }
}
```

```php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavedCard extends Model
{
    protected $guarded = [];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Store the card token once the card is verified, from verify()'s result or card_request.succeeded. Safe to repeat. */
    public function activate(?string $cardToken, ?string $lastFour, ?string $scheme, ?string $expiry): void
    {
        if (!$cardToken || $this->status === 'deleted') {
            return;
        }

        $this->update([
            'status' => 'active',
            'card_token' => $cardToken,
            'last_four' => $lastFour,
            'scheme' => $scheme,
            'expiry' => $expiry,
        ]);
    }
}
```

```php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Chargeback extends Model
{
    protected $guarded = [];

    protected $casts = ['dispute_deadline' => 'datetime'];

    /** Upsert from a chargeback object as the API returns it (snake_case keys). */
    public static function syncFromDimePay(array $chargeback): self
    {
        $payment = Payment::findByDimePayTokens($chargeback['transaction_id'] ?? null, $chargeback['order_id'] ?? null);

        $record = static::updateOrCreate(['dimepay_token' => $chargeback['token']], [
            'payment_id' => $payment?->id,
            'status' => $chargeback['status'],
            'reason_code' => $chargeback['reason_code'] ?? null,
            'amount' => $chargeback['amount'],
            'currency' => $chargeback['currency'],
            'dispute_deadline' => $chargeback['dispute_deadline'] ?? null,
        ]);

        if ($record->wasRecentlyCreated) {
            // Tell whoever handles disputes. They have until dispute_deadline (about 30 days) to respond.
            // Notification::route('mail', 'disputes@yourapp.com')->notify(new ChargebackReceived($record));
        }

        return $record;
    }
}
```

`PaymentRefund` is a plain model with `$guarded = []`, and `User` needs a `savedCards(): HasMany`.

---

## 5. Webhooks: one listener for everything

For every delivery to `/dimepay/webhook`, the SDK:

1. **Verifies the signature** (`X-Dime-Signature`, HMAC-SHA256 of the raw body) and rejects anything else.
2. **Drops duplicates** by `event_id`, unless the earlier copy failed to process.
3. **Stores it** in `webhook_calls`, **queues it**, and answers `200` at once. DimePay needs a 2xx within 7 seconds.
4. **Fires Laravel events** from the queued job: `dimepay-webhooks::<event_type>` and `DimePayWebhookReceived`,
   each with a `DimePayWebhook`.

Your part: find your record, apply the change in a way that's safe to repeat, and ignore event types you don't
handle.

### What each card event means

| Event | When | Find your record by | Do |
|---|---|---|---|
| `payment.authorised` | A hold was placed (`authorize()`) | `transaction.order.origin_id` | `authorised`; keep `transaction.token` |
| `payment.authorisation_incremented` | A hold was raised (`increment()`) | `transaction.order.origin_id` | `transaction.amount` is the new total; `increment.amount` is what was added |
| `payment.succeeded` | Money captured: hosted page paid, `sale()`, `capture()` | `transaction.order.origin_id` | `paid`, then fulfil |
| `payment.failed` | A payment, hold, capture or void was declined or errored | `transaction.order.origin_id` | `failed`, unless the payment has already moved further. `transaction.error_code` / `error_message` say why |
| `payment.voided` | A hold was released (`void()`) | `transaction.order.origin_id` | `voided` |
| `payment.abandoned` | A hosted-page order sat unpaid for an hour and never reached the processor | `transaction.order.origin_id` | `abandoned`; release reserved stock |
| `payment.settled` | The money was credited to your Dime wallet | `transaction.order.origin_id` | `settled_at` |
| `refund.processed` | A refund was recorded, through the API **or the Dime dashboard** | `refund.transaction_id` (the payment's `txn_…`) | Record the refund `refund.refund_id` for `refund.amount` |
| `chargeback.*` | A chargeback was raised or changed status | `chargeback.transaction_id` / `order_id` (tokens) | Read the chargeback and upsert it: [section 11](#11-chargebacks) |
| `card_request.card_saved` | Only when the bank asked for 3-D Secure while saving | `resource_id` (`crq_…`) | Nothing. The card can't be charged yet |
| `card_request.succeeded` | The customer verified the card | `resource_id` (`crq_…`) | Store `card.token` (`crd_…`) |
| `card_request.failed` | The card couldn't be saved, or the amount was wrong three times | `resource_id` (`crq_…`) | `failed`; the customer must start again |
| `card_request.card_deleted` | `cards()->delete()` removed the card | `resource_id` (`crq_…`) | `deleted`; the `crd_…` token no longer works |
| `subscription.created` | **The first payment of a subscription order.** It replaces `payment.succeeded` for that payment | `transaction.order.origin_id` | Same as `payment.succeeded`: [section 12](#12-subscriptions) |

Webhooks fire only for objects created through API v2, which is everything this SDK creates. Payment links and
storefront orders made in the Dime dashboard produce no events.

### The listener

```php
namespace App\Listeners;

use App\Models\Chargeback;
use App\Models\Payment;
use App\Models\SavedCard;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Str;
use Osoobe\DimePay\Contracts\DimePayClientInterface;
use Osoobe\DimePay\Webhooks\DimePayWebhook;

class DimePayWebhookSubscriber
{
    public function subscribe(Dispatcher $events): array
    {
        return [
            'dimepay-webhooks::payment.authorised' => 'onPayment',
            'dimepay-webhooks::payment.succeeded' => 'onPayment',
            'dimepay-webhooks::payment.failed' => 'onPayment',
            'dimepay-webhooks::payment.voided' => 'onPayment',
            'dimepay-webhooks::payment.abandoned' => 'onPayment',
            'dimepay-webhooks::subscription.created' => 'onPayment',   // a subscription's first payment
            'dimepay-webhooks::payment.authorisation_incremented' => 'onIncrement',
            'dimepay-webhooks::payment.settled' => 'onSettled',
            'dimepay-webhooks::refund.processed' => 'onRefund',
            'dimepay-webhooks::chargeback.created' => 'onChargeback',
            'dimepay-webhooks::chargeback.under_review' => 'onChargeback',
            'dimepay-webhooks::chargeback.represented' => 'onChargeback',
            'dimepay-webhooks::chargeback.won' => 'onChargeback',
            'dimepay-webhooks::chargeback.lost' => 'onChargeback',
            'dimepay-webhooks::chargeback.accepted' => 'onChargeback',
            'dimepay-webhooks::card_request.succeeded' => 'onCardVerified',
            'dimepay-webhooks::card_request.failed' => 'onCardFailed',
            'dimepay-webhooks::card_request.card_deleted' => 'onCardDeleted',
        ];
    }

    public function onPayment(DimePayWebhook $webhook): void
    {
        $this->paymentFor($webhook)?->applyTransaction(
            $webhook->get('transaction.status'),
            $webhook->get('transaction.token'),
            $webhook->get('transaction.source_details.last_four_digits'),
            orderToken: $webhook->get('transaction.order.token'),
        );
    }

    public function onIncrement(DimePayWebhook $webhook): void
    {
        $this->paymentFor($webhook)?->raiseAmountTo((float) $webhook->get('transaction.amount'));
    }

    public function onSettled(DimePayWebhook $webhook): void
    {
        $payment = $this->paymentFor($webhook);

        if ($payment && !$payment->settled_at) {
            $payment->update(['settled_at' => now()]);
        }
    }

    public function onRefund(DimePayWebhook $webhook): void
    {
        Payment::findByDimePayTokens($webhook->get('refund.transaction_id'), $webhook->get('transaction.order.token'))
            ?->recordRefund($webhook->get('refund.refund_id'), (float) $webhook->get('refund.amount'));
    }

    public function onChargeback(DimePayWebhook $webhook): void
    {
        // The payload leaves out dispute_deadline, notes and the customer, so read the chargeback.
        // That also gives its current status, whatever order the events arrive in.
        $token = $webhook->get('chargeback.token');

        Chargeback::syncFromDimePay(app(DimePayClientInterface::class)->get('/chargebacks/'.rawurlencode($token)));
    }

    public function onCardVerified(DimePayWebhook $webhook): void
    {
        $this->savedCardFor($webhook)?->activate(
            $webhook->get('card.token'),
            $webhook->get('card.last_four_digits'),
            $webhook->get('card.card_scheme'),
            $webhook->get('card.card_expiry'),
        );
    }

    public function onCardFailed(DimePayWebhook $webhook): void
    {
        $card = $this->savedCardFor($webhook);

        if ($card?->status === 'pending') {
            $card->update(['status' => 'failed']);
        }
    }

    public function onCardDeleted(DimePayWebhook $webhook): void
    {
        $this->savedCardFor($webhook)?->update(['status' => 'deleted', 'card_token' => null]);
    }

    /** Payment events carry the id you sent. Not found: not one of this app's payments, so ignore it. */
    private function paymentFor(DimePayWebhook $webhook): ?Payment
    {
        $id = $webhook->get('transaction.order.origin_id');

        return is_string($id) && Str::isUuid($id) ? Payment::find($id) : null;
    }

    private function savedCardFor(DimePayWebhook $webhook): ?SavedCard
    {
        return $webhook->resourceId ? SavedCard::firstWhere('card_request_token', $webhook->resourceId) : null;
    }
}
```

Register it in `AppServiceProvider::boot()`:

```php
use App\Listeners\DimePayWebhookSubscriber;
use Illuminate\Support\Facades\Event;

Event::subscribe(DimePayWebhookSubscriber::class);
```

**Rules the listener follows:**

- **It runs on the queue,** after DimePay already has its `200`. It can take its time and call the API.
- **Order doesn't matter.** Events arrive out of order. Statuses only move forward (`Payment::RANK`), and
  chargebacks are read back from the API.
- **Repeats don't matter.** The SDK drops repeated `event_id`s, but the same change also arrives from your own
  call's result. Every write is an upsert or a forward-only update.
- **Create your record before calling DimePay.** Then the webhook always finds it, even when it arrives before the
  call returns.
- **Let exceptions propagate.** A failing listener fails the job, which is recorded in `webhook_calls.exception`.
  The queue retries it, and you can re-run it after a fix ([section 14](#14-reconciliation-and-recovery)).
  Catching and ignoring the exception loses the event.
- **Ignore what you don't handle.** DimePay adds event types over time.

---

## 6. Flow A: checkout on the hosted page

```php
use Illuminate\Support\Str;
use Osoobe\DimePay\Data\Orders\CreateOrderData;
use Osoobe\DimePay\Data\Orders\OrderItemData;
use Osoobe\DimePay\Facades\DimePay;

class CheckoutController
{
    public function store(Request $request): RedirectResponse
    {
        // 1. Your record first, with the id DimePay will echo back.
        $payment = Payment::create([
            'id' => (string) Str::uuid(),
            'user_id' => $request->user()->id,
            'kind' => 'hosted',
            'amount' => 5000,
            'currency' => 'JMD',
        ]);

        // 2. The order. Not retried by the SDK: see section 13 if it times out.
        $order = DimePay::orders()->create(new CreateOrderData(
            id: $payment->id,
            total: 5000,
            subtotal: 5000,
            currency: 'JMD',
            email: $request->user()->email,
            referenceTransactionId: $payment->id,
            items: [new OrderItemData(name: 'Blue T-shirt', price: 2500, quantity: 2, sku: 'TS-BLU')],
            redirectUrl: route('checkout.return', $payment),   // carries your id: the redirect itself tells you nothing reliable
            sendReceiptEmail: true,
        ));

        $payment->update(['dimepay_order_token' => $order->token]);

        // 3. The buyer pays on DimePay's page.
        return redirect()->away($order->paymentUrl);
    }

    public function return(Request $request, Payment $payment): View
    {
        abort_unless($request->user()->is($payment->user), 404);

        // Show the payment as it stands: "paid", or "confirming your payment…" with a refresh.
        return view('checkout.return', ['payment' => $payment]);
    }
}
```

4. `payment.succeeded` arrives. The listener marks the payment `paid`, saves the `txn_…` token, and fulfils the order.

**Don't mark the payment paid on the return page.** The redirect isn't signed. Its query string
(`status`, `order_id`, `origin_id`, `transaction_id`, which in sandbox holds the order token) is only a hint. The return page may show `DimePay::orders()->find($payment->dimepay_order_token)->status` to the buyer
while the webhook is on its way, but only the webhook (or reconciliation) should change the record.

Notes:

- `payments()->hostedPage()` takes the same `CreateOrderData` and creates the same order. It returns less
  (`token`, `paymentUrl`, …). Use either.
- A hosted-page order can have several transactions, one per attempt, so a `payment.failed` isn't necessarily the
  end. The status ranking lets a later `payment.succeeded` win.
- `payment.abandoned` comes when the order sat unpaid for an hour. Release anything you reserved.
- `tokenize: true` stores the card on DimePay's side, which subscriptions need. It does **not** give you a `crd_…`
  token to charge yourself later. For that, use [Flow B](#7-flow-b-save-a-card).

---

## 7. Flow B: save a card

The customer enters the card on DimePay's page, so card numbers never touch your app. Saving a card takes the
customer through two steps:

1. They enter the card on `cardUrl`. DimePay places a small verification charge on it: a random 0.30–0.99 USD,
   converted to the request's currency, and not refunded. In sandbox it is always 65.
2. They read the amount from their statement and type it into **your** form, and you submit it with `verify()`.
   That returns the card token.

```php
// routes/web.php
Route::middleware('auth')->group(function () {
    Route::post('/cards', [SavedCardController::class, 'store'])->name('cards.store');
    Route::get('/cards/{card}/return', [SavedCardController::class, 'return'])->name('cards.return');
    Route::post('/cards/{card}/verify', [SavedCardController::class, 'verify'])->name('cards.verify');
});

// routes/api.php: answers DimePay's per-request POST and ignores it (see the note below)
Route::post('/dimepay/card-callback', fn () => response()->noContent());
```

```php
use Osoobe\DimePay\Data\Cards\CardRequestData;
use Osoobe\DimePay\Exceptions\DimePayCardException;
use Osoobe\DimePay\Exceptions\DimePayValidationException;
use Osoobe\DimePay\Facades\DimePay;

class SavedCardController
{
    public function store(Request $request): RedirectResponse
    {
        $card = $request->user()->savedCards()->create([
            'ip_address' => $request->ip(),   // for charges the customer doesn't start themselves: see section 8
        ]);

        $cardRequest = DimePay::cards()->requestToken(new CardRequestData(
            webhookUrl: url('/api/dimepay/card-callback'),   // required by DimePay
            id: (string) $card->id,                         // your reference; comes back as referenceId
            currency: 'JMD',
            redirectUrl: route('cards.return', $card),
        ));

        $card->update(['card_request_token' => $cardRequest->token]);   // crq_…

        return redirect()->away($cardRequest->cardUrl);
    }

    public function return(Request $request, SavedCard $card): View|RedirectResponse
    {
        abort_unless($request->user()->is($card->user), 404);

        $status = DimePay::cards()->findRequest($card->card_request_token)->status;

        if ($status === 'VERIFICATION') {
            return view('cards.verify', ['card' => $card]);   // "Enter the amount we charged to your card"
        }

        if ($status === 'FAILED') {
            $card->update(['status' => 'failed']);

            return redirect()->route('cards.index')->withErrors('We could not save that card. Please try again.');
        }

        return redirect()->route('cards.index');   // SUCCESS (already verified) or STARTED (card not entered)
    }

    public function verify(Request $request, SavedCard $card): RedirectResponse
    {
        abort_unless($request->user()->is($card->user), 404);

        $amount = (float) $request->validate(['amount' => ['required', 'numeric', 'gt:0']])['amount'];

        try {
            $verified = DimePay::cards()->verify($card->card_request_token, $amount);
        } catch (DimePayCardException|DimePayValidationException) {
            // 402: wrong amount. The third wrong amount closes the request; verify then returns 400.
            if (DimePay::cards()->findRequest($card->card_request_token)->status === 'FAILED') {
                $card->update(['status' => 'failed']);

                return redirect()->route('cards.index')->withErrors('Too many wrong amounts. Please add the card again.');
            }

            return back()->withErrors(['amount' => 'That amount does not match your statement. Please check it and try again.']);
        }

        $card->activate($verified->token, $verified->lastFourDigits, $verified->cardScheme, $verified->cardExpiry);

        return redirect()->route('cards.index')->with('status', 'Card saved.');
    }
}
```

`card_request.succeeded` also arrives and calls `activate()` again, which changes nothing.

Notes:

- **The `webhookUrl` callback.** DimePay requires `webhookUrl` on every tokenization request and POSTs the outcome to
  it. That POST is **not** signed with your webhook secret (checked in sandbox), so don't act on it. Don't point it
  at `/dimepay/webhook` either: it rejects the POST with `403`, and DimePay keeps retrying. Give it a route that
  answers `204`, as above. Act on the signed `card_request.*` events instead.
- **Give the customer time.** The verification charge can take a while to show on a statement. Keep pending cards in
  the customer's card list with a "Verify" link back to the form.
- **Which token is which.** `findRequest()`, `verify()`, `find()` and `delete()` take the `crq_…` token. Only `sale()`
  and `authorize()` take the `crd_…` token.
- **Expiry.** Watch `expiry` (`MM/YY`) and ask the customer to add a new card before it lapses. Decide from the date,
  not from `card.expired` in `card_request.succeeded`: that flag belongs to the card request and is `true` once the
  request is used up, even for a card that expires years from now (checked in sandbox). Only `cards()->find()`'s
  `expired` describes the card.
- **Removing a card:**

  ```php
  DimePay::cards()->delete($card->card_request_token);   // the crq_… token
  $card->update(['status' => 'deleted', 'card_token' => null]);
  ```

  This can't be undone, and it fails while an active subscription bills the card.

---

## 8. Flow C: charge a saved card

One service for sales and holds, so both handle every outcome the same way:

```php
namespace App\Payments;

use App\Models\Payment;
use App\Models\SavedCard;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Str;
use Osoobe\DimePay\Data\Payments\DirectPaymentData;
use Osoobe\DimePay\Exceptions\DimePayCardException;
use Osoobe\DimePay\Exceptions\DimePayException;
use Osoobe\DimePay\Exceptions\DimePayServerException;
use Osoobe\DimePay\Facades\DimePay;
use RuntimeException;

class CardCharges
{
    /** Charge now. Status `paid` on success. */
    public function sale(SavedCard $card, float $amount, string $currency, ?string $buyerIp = null): Payment
    {
        return $this->charge('sale', $card, $amount, $currency, $buyerIp);
    }

    /** Hold the funds. Status `authorised` on success: capture or void it later (section 9). */
    public function authorize(SavedCard $card, float $amount, string $currency, ?string $buyerIp = null): Payment
    {
        return $this->charge('auth', $card, $amount, $currency, $buyerIp);
    }

    private function charge(string $kind, SavedCard $card, float $amount, string $currency, ?string $buyerIp): Payment
    {
        if ($card->status !== 'active') {
            throw new RuntimeException('This card cannot be charged.');
        }

        // 1. Record the attempt before calling DimePay, so the webhook always finds it.
        $payment = Payment::create([
            'id' => (string) Str::uuid(),
            'user_id' => $card->user_id,
            'kind' => $kind,
            'amount' => $amount,
            'currency' => $currency,
        ]);

        $data = new DirectPaymentData(
            id: $payment->id,
            cardToken: $card->card_token,              // crd_…
            total: $amount,
            subtotal: $amount,
            currency: $currency,
            email: $card->user->email,
            ipAddress: $buyerIp ?? $card->ip_address,
            referenceTransactionId: $payment->id,
        );

        try {
            $result = $kind === 'sale' ? DimePay::payments()->sale($data) : DimePay::payments()->authorize($data);
        } catch (DimePayCardException $e) {
            $payment->update(['status' => 'failed', 'failure_message' => $e->getMessage()]);

            throw $e;   // declined: the message is safe to show the buyer
        } catch (DimePayServerException $e) {
            $payment->update(['status' => 'unknown']);   // may have gone through: never just charge again (section 13)

            throw $e;
        } catch (DimePayException $e) {
            // Wrapping a ConnectionException: timeout or no connection, so the outcome is unknown too.
            // Anything else (400, 401, 403, 404): rejected, and nothing moved.
            $unknown = $e->getPrevious() instanceof ConnectionException;
            $payment->update(['status' => $unknown ? 'unknown' : 'failed', 'failure_message' => $e->getMessage()]);

            throw $e;
        }

        // 2. Record the result. The webhook for this charge may already have done it; that's fine.
        $payment->applyTransaction($result->status, $result->token, $result->lastFourDigits);

        return $payment;
    }
}
```

Notes:

- **`ipAddress` is required** on every sale and hold: the processor uses it for risk scoring. When the buyer is on
  your site, pass `$request->ip()`. For a charge they don't start themselves, such as a scheduled one, this guide
  suggests the IP you recorded when they saved the card.
- **A new id for every attempt.** DimePay doesn't reject a repeated id, and `transactions()->list(['order_id' => …])`
  is how you check an unknown outcome. One id per attempt keeps that check unambiguous.
- **No minimum.** Sales and holds have no minimum amount (orders do).
- **Your own recurring billing** is this flow on a schedule: you choose the amounts and dates and handle declines
  yourself. To have DimePay run the schedule instead, see [section 12](#12-subscriptions).

---

## 9. Flow D: hold now, capture later

Hold the funds when the amount isn't final yet (shipping, bookings, rentals). Then capture what's held, or release it.

```php
$payment = app(CardCharges::class)->authorize($card, 15000, 'JMD', $request->ip());   // authorised
$txn = $payment->dimepay_transaction_token;                                           // txn_…

// Raise the hold: the amount to ADD, not the new total.
$result = DimePay::payments()->increment($txn, 2500);
$payment->raiseAmountTo((float) $result->amount);                                     // the new total: 17500

// Take the money: the whole held amount.
$result = DimePay::payments()->capture($txn);
$payment->applyTransaction($result->status, $result->token);                          // COMPLETE: paid

// Or release the hold instead.
$result = DimePay::payments()->void($txn);
$payment->applyTransaction($result->status, $result->token);                          // VOID: voided
```

| Situation | What you get | What to do |
|---|---|---|
| Capture, void or increment on a transaction that isn't `AUTHORISED` (already captured or voided) | `DimePayNotFoundException` (404) | Read `transactions()->find($txn)->status` and apply it |
| Another capture, void or increase is already running on it | `DimePayException`, `getStatus() === 409` | Wait, then read the transaction |
| Increase declined | `DimePayCardException` (402) | The hold is unchanged and can still be captured |
| Increase not available: Dime Bridge, subscription, or a payment processed in another currency | `DimePayValidationException`, `getErrorCode() === 'parameter_unsupported'` | Void it and authorize the new total |
| Increase timed out | `DimePayServerException`, or a `DimePayException` wrapping a `ConnectionException` | **Read `transactions()->find($txn)->amount` before sending it again.** Sending it twice raises the hold twice |

- **Partial capture isn't supported.** To take less than you held, either void and `sale()` the smaller amount, or
  capture and refund the difference.
- **Increases depend on the card.** Whether an issuer accepts one depends on the card and your merchant category.
  Networks offer it mainly for lodging, vehicle rental and similar.
- **Holds don't last indefinitely,** and the API reference doesn't say for how long. Capture or void as soon as you
  know the final amount.
- **Webhooks:** `payment.authorised`, `payment.authorisation_incremented` (`increment.amount` was added,
  `increment.previous_amount` was held before), `payment.succeeded` on capture, `payment.voided`, and `payment.failed`
  if a capture or void fails. The listener already handles them all.

---

## 10. Refunds

```php
use Osoobe\DimePay\Exceptions\DimePayCardException;
use Osoobe\DimePay\Facades\DimePay;

public function refund(Payment $payment, ?float $amount = null): void   // null: everything not yet refunded
{
    if ($payment->status !== 'paid') {
        throw new RuntimeException('Only a captured payment can be refunded. Void a hold instead.');
    }

    if ($payment->chargebacks()->exists()) {
        throw new RuntimeException('This payment has a chargeback. Respond to it instead of refunding.');
    }

    try {
        $refund = DimePay::payments()->refund($payment->dimepay_transaction_token, $amount);
    } catch (DimePayCardException $e) {
        // 402: rejected, e.g. more than remains. Someone may have refunded from the Dime dashboard.
        throw $e;
    }

    $payment->recordRefund($refund->token, (float) $refund->amount);   // a new txn_…, status REFUND or PARTIAL_REFUND
}
```

`refund.processed` then arrives and calls `recordRefund()` with the same refund token, which changes nothing. Refunds
made **in the Dime dashboard** reach you only this way, which is why the listener handles `refund.processed` even if
your app never refunds.

Notes:

- **Partial refunds** can be repeated until the payment is fully refunded. Omit `$amount` to refund whatever is left.
- **Right after a sale,** `refund()` can throw `DimePayValidationException` (400, "ledger is not found") until
  DimePay has booked the sale: under 30 seconds in sandbox. Nothing was refunded, so trying again later is safe.
- **Each refund is its own transaction.** Its `referenceTransactionId` is the payment's token. The payment keeps
  status `COMPLETE`, and its `refunded` flag turns `true` once it's fully refunded.
- **Fees.** `refundFees` is often `null` on the response. It's usually on `transactions()->find($refund->token)`
  within 15–30 seconds.
- **Not retried.** After a `DimePayServerException` or a timeout, list the payment's transactions
  (`transactions()->list(['order_id' => $payment->id])`). Look for a `REFUND` / `PARTIAL_REFUND` whose
  `referenceTransactionId` is the payment's token before trying again.
- **USD.** A payment that DimePay switched to USD (`usdConversion` is set) is refunded in USD.
- **Holds aren't refunded:** void them. **Dime Bridge** payments can say who funds a partial refund: see
  [BridgeRefundOptionsData](../README.md#dime-bridge).

---

## 11. Chargebacks

A chargeback is the cardholder disputing a payment with their bank. DimePay tells you with `chargeback.created`,
and you have until `dispute_deadline` (30 days) to dispute or accept it.

| Status | Meaning | Your move |
|---|---|---|
| `RECEIVED` | New, waiting for your response | Dispute (`UNDER_REVIEW`) or accept (`ACCEPTED`) before `dispute_deadline` |
| `UNDER_REVIEW` | You disputed it; Dime is reviewing | Wait |
| `REPRESENTED` | Your dispute is with the card network | Wait |
| `WON` | You won: the amount and the fee come back to you | Done |
| `LOST` | You lost | Done |
| `ACCEPTED` | You accepted it, or the deadline passed without a response | Done |

The SDK has no chargebacks service yet. Call the API through the client, which returns the decoded JSON
(snake_case keys):

```php
use Osoobe\DimePay\Contracts\DimePayClientInterface;

$dimepay = app(DimePayClientInterface::class);

// Waiting for a response, newest first: ['object' => 'list', 'data' => [...], 'has_more' => bool]
$page = $dimepay->get('/chargebacks', ['status' => 'RECEIVED', 'limit' => 100]);
// Next page: the same call with 'starting_after' => the last chargeback's token.

// One chargeback, with notes, evidence files and the customer
$chargeback = $dimepay->get('/chargebacks/'.rawurlencode($token));

// Dispute it…
$dimepay->put('/chargebacks/'.rawurlencode($token).'/dispute', [
    'status' => 'UNDER_REVIEW',
    'notes' => 'Delivered 2026-10-20 and signed for by J. Chen. Tracking 1Z999AA10123456784.',
]);

// …or accept it
$dimepay->put('/chargebacks/'.rawurlencode($token).'/dispute', ['status' => 'ACCEPTED']);
```

Rules:

- **You can respond once,** and the choice is final.
- **Evidence files can't be sent through the API.** Upload them in the merchant portal. `notes` goes to Dime
  compliance as a message. It isn't stored in the chargeback's `notes` field.
- **Errors:** `DimePayNotFoundException` (404) means the chargeback is already `WON`, `LOST` or `ACCEPTED`, or its
  deadline has passed. `DimePayValidationException` (400) means it's already `UNDER_REVIEW` or `REPRESENTED`.
- **Mind the deadline yourself.** A chargeback whose window closes becomes `ACCEPTED` the next time it's read, so
  `chargeback.accepted` for a missed deadline can arrive after the deadline. `Chargeback::syncFromDimePay()` stores
  `dispute_deadline`: schedule a reminder from it.

How chargebacks interact with the rest:

- **Don't refund a disputed payment.** The chargeback already returns the money to the cardholder, so a refund on
  top pays them twice. Accept the chargeback instead. `refund()` in [section 10](#10-refunds) refuses for that reason.
- **Saved cards.** If the reason is `FRAUD` and the payment came from a saved card, consider deleting the card
  (`cards()->delete($card->card_request_token)`) and stopping further charges to it.
- **Matching.** The webhook names the payment by `chargeback.transaction_id` (`txn_…`) and `chargeback.order_id`
  (`ord_…`), never by your id. That only works if you saved those tokens ([section 2](#2-identifiers-to-keep)).

---

## 12. Subscriptions

With `isSubscription: true` on an order, DimePay bills the card on a schedule. Setup is in the
[README](../README.md#recurring--subscriptions). For combining with the rest:

- **The first payment arrives as `subscription.created`, not `payment.succeeded`.** A checkout that listens only for
  `payment.succeeded` never sees a subscription order paid. The listener above sends `subscription.created` to
  `onPayment()`: `payload.transaction` is the payment.
- **Renewals** arrive as `subscription.renewed` (`payload.transaction` is the payment, `payload.invoice` the invoice
  it paid). A failed renewal arrives as `subscription.past_due`. Key them by the subscription's token
  (`$webhook->resourceId`), which you can store from `subscription.created`.
- **`subscription.paused`, `subscription.resumed` and `subscription.cancelled`** report status changes.
- **A card that an active subscription bills can't be deleted.**
- Cancelling, pausing and resuming through the API aren't in the SDK yet.

The alternative is your own schedule calling `CardCharges::sale()` ([Flow C](#8-flow-c-charge-a-saved-card)). You
control amounts and timing, and you handle declines and retries yourself.

---

## 13. Errors and unknown outcomes

| Exception | HTTP | In card flows it means | Do |
|---|---|---|---|
| `DimePayValidationException` | 400 | Bad request; unknown filter; `parameter_unsupported` increase; dispute not allowed in this status; verify on a closed request | Fix the request. Nothing moved |
| `DimePayAuthException` | 401 / 403 | Keys don't match or are from the other environment; key lacks the `payment` scope; Bridge not enabled | `php artisan dimepay:ping` |
| `DimePayCardException` | 402 | Declined (sale, auth, increase); wrong verification amount; refund rejected | For declines, `getMessage()` is safe to show the buyer |
| `DimePayNotFoundException` | 404 | Unknown token; capture, void or increase on a transaction that isn't `AUTHORISED`; dispute on a closed chargeback | Read the current state |
| `DimePayException`, `getStatus() === 409` | 409 | A capture, void or increase is already running | Wait, then read the transaction |
| `DimePayServerException` | 5xx | Outcome **unknown** on order, sale, auth, refund | Check before retrying |
| `DimePayException` whose `getPrevious()` is a `ConnectionException` | none | Timeout or no connection: outcome **unknown** | Check before retrying |

Every exception has `getErrorCode()`, `getErrorType()` (`invalid_request_error`, `card_error`, `idempotency_error`,
`api_error`) and `getParam()`.

**Nothing that moves money is retried automatically.** The SDK retries only `GET`s and requests with an
`Idempotency-Key`. After an unknown outcome, check first:

| Call | How to check |
|---|---|
| `orders()->create()`, `payments()->hostedPage()` | `DimePay::orders()->list(['origin_id' => $payment->id])->data[0] ?? null`. If found, use it instead of creating another |
| `sale()`, `authorize()` | `DimePay::transactions()->list(['order_id' => $payment->id])` |
| `refund()` | The same list: a `REFUND` / `PARTIAL_REFUND` whose `referenceTransactionId` is the payment's token |
| `increment()` | `DimePay::transactions()->find($txn)->amount` |
| `capture()`, `void()` | `DimePay::transactions()->find($txn)->status` |

```php
// Settle an unknown sale or hold
foreach (DimePay::transactions()->list(['order_id' => $payment->id]) as $transaction) {
    $payment->applyTransaction($transaction->status, $transaction->token, $transaction->lastFourDigits);
}
```

If nothing is found, the charge may still be in flight. Check again later; the webhook may also settle it. Only once
it stays empty should you treat it as not charged and start a new attempt, with a new id.

---

## 14. Reconciliation and recovery

### A scheduled check

Webhooks can be delayed, and your queue can be down. A small scheduled job settles anything left hanging:

```php
// routes/console.php
use App\Models\Payment;
use Illuminate\Support\Facades\Schedule;
use Osoobe\DimePay\Facades\DimePay;

Schedule::call(function () {
    Payment::whereIn('status', ['pending', 'unknown'])
        ->whereBetween('created_at', [now()->subDays(2), now()->subMinutes(10)])
        ->each(function (Payment $payment) {
            foreach (DimePay::transactions()->list(['order_id' => $payment->id]) as $transaction) {
                $payment->applyTransaction($transaction->status, $transaction->token, $transaction->lastFourDigits);
            }
        });
})->everyTenMinutes()->name('dimepay-reconcile')->withoutOverlapping();
```

A hosted-page payment that never got a transaction was never paid. `payment.abandoned` normally says so after an
hour.

### When a listener failed

The failure is in `webhook_calls.exception`. After fixing the listener, either:

- **Re-run it locally:**

  ```php
  use Osoobe\DimePay\Webhooks\DimePayWebhookCall;
  use Osoobe\DimePay\Webhooks\ProcessDimePayWebhookJob;

  DimePayWebhookCall::where('name', 'dimepay')->whereNotNull('exception')->each(function ($call) {
      $call->clearException();
      ProcessDimePayWebhookJob::dispatch($call);
  });
  ```

- **Or have DimePay send it again** with `DimePay::webhooks()->replayEvent('whe_…')`. The SDK processes a replay
  because the earlier copy failed.

### When deliveries failed

If your endpoint was down, DimePay makes 9 attempts over about 3 days. To recover sooner, or after it gives up:

```php
use Osoobe\DimePay\Enums\WebhookEventType;

foreach (DimePay::webhooks()->listEvents(WebhookEventType::PaymentSucceeded, limit: 100) as $event) {
    if (($event->deliveries[0]->status ?? null) === 'FAILED') {
        DimePay::webhooks()->replayEvent($event->token);   // whe_…, not evt_…
    }
}
```

Run the same loop for `refund.processed` and `chargeback.created`.

### Settlement

`payment.settled` means the money reached your Dime wallet. `transactions()->find($txn)` has `fees` and
`finalAmount` (what settled after fees) for your accounting.

---

## 15. Testing

**Your listener, without HTTP:**

```php
use App\Models\Payment;
use Illuminate\Support\Str;
use Osoobe\DimePay\Webhooks\DimePayWebhook;

it('marks a hosted-page payment paid', function () {
    $payment = Payment::create(['id' => (string) Str::uuid(), 'kind' => 'hosted', 'amount' => 5000, 'currency' => 'JMD']);

    event('dimepay-webhooks::payment.succeeded', [DimePayWebhook::fromArray([
        'event_id' => 'evt_test_1',
        'event_type' => 'payment.succeeded',
        'resource_type' => 'payment',
        'resource_id' => 'txn_20261027_PBFpP02',
        'payload' => ['transaction' => [
            'token' => 'txn_20261027_PBFpP02',
            'status' => 'COMPLETE',
            'order' => ['token' => 'ord_20261027_V1StGXR', 'origin_id' => $payment->id],
        ]],
    ])]);

    expect($payment->fresh())
        ->status->toBe('paid')
        ->dimepay_transaction_token->toBe('txn_20261027_PBFpP02');
});
```

Worth testing too: the same event twice (still one fulfilment), `payment.failed` after `payment.succeeded` (still
`paid`), and `refund.processed` after a `refund()` call (one refund row).

**The full HTTP path,** with a signed body: [Testing your handlers](../README.md#testing-your-handlers).
**SDK calls,** with `Http::fake()`: [Testing Your App](../README.md#testing-your-app).

**Against the sandbox:**

- Test cards are in [Sandbox Credentials](../README.md#sandbox-credentials). The verification amount is always `65`
  (`1.58`, `28` and `32.46` also work).
- Webhooks need a public URL: see [section 3](#3-set-up).
- With `QUEUE_CONNECTION=sync`, listeners run inside the webhook request. That's convenient locally. In production,
  use a real queue: DimePay waits only 7 seconds.

---

## 16. Go-live checklist

- [ ] `DIMEPAY_ENV=production` with production keys, and `php artisan dimepay:ping` passes
- [ ] A webhook endpoint registered for the production URL, and its secret in `DIMEPAY_WEBHOOK_SECRET`
- [ ] A supervised queue worker
- [ ] The listener handles `payment.*`, `refund.processed`, `chargeback.*`, `card_request.*`, and
      `subscription.created` if you sell subscriptions
- [ ] `ord_…`, `txn_…`, `crq_…` and `crd_…` tokens are stored
- [ ] Your record is created before every call to DimePay
- [ ] Unknown outcomes are settled by a scheduled check, never by charging again
- [ ] Someone is notified of new chargebacks, with the deadline
- [ ] Refunds are blocked on payments with a chargeback

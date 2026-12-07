# Changelog

All notable changes to `osoobe/dimepay-laravel-sdk` will be documented here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

The SDK now runs entirely on DimePay API v2. This is a breaking release (2.0.0): request and response
DTOs follow the v2 shapes. See **Upgrading** below.

### Upgrading
- **Config:** `base_urls` now points at `/dapi/v2`. A published `config/dimepay.php` still has the v1 URLs:
  republish it (`php artisan vendor:publish --tag=dimepay-config --force`) or change `base_urls` to
  `…/dapi/v2`, and unset `DIMEPAY_PRODUCTION_URL` / `DIMEPAY_SANDBOX_URL` if they point at v1. Remove `v2_base_urls`.
- **Webhooks:** register your endpoint with `php artisan dimepay:webhook:register` and set `DIMEPAY_WEBHOOK_SECRET`.
  Orders no longer take a `webhookUrl`; every event goes to the registered endpoint.
- **Orders:** `id` must be a UUID. `create()` returns `OrderResponseData`; redirect to `$order->paymentUrl`
  (was `orderUrl`). `ipAddress`, `webhookUrl`, `fulfilled`, `taxes` and `split` are gone from `CreateOrderData`.
- **Charges:** `DirectPaymentData` takes `cardToken` instead of `paymentParams`. Results are keyed by `token`
  (was `id`): pass `$payment->token` to capture, void, refund and increment.
- **Cards:** `CardRequestData` requires `webhookUrl`. Verify the card with `cards()->verify()` before `find()`.
- **Dime Bridge:** replace `split` with `bridge: new BridgePaymentData(destination: 'brm_…', fee: …)`.

### Security
- **Webhook signatures are now verified.** `DimePaySignatureValidator` previously accepted every request,
  so anyone could POST a forged event to `/dimepay/webhook`. It now checks `X-Dime-Signature: v1=<hex>`
  (HMAC-SHA256 of the raw body) with a constant-time compare, and **fails closed** when no secret is configured.
- The client never auto-retries non-idempotent requests (`POST /payments/sale`, `/auth`, `/orders`,
  `/hosted-page`, `PUT /payments/refund`), which could otherwise double-charge after a timeout.
- Webhook signing secrets and card fields are redacted from SDK logs and from `DimePayRequestFailed` payloads.

### Added
- `DimePayClient` is now the v2 transport: `X-Dime-Client` + Bearer auth, plain JSON, v2 error shape, `DELETE`,
  query strings (booleans sent as `true`/`false`), and `paymentPageUrl()`.
- `DimePay::transactions()`: `list()` with filters (e.g. `order_id`, to check a timed-out sale) and `find()`.
- `orders()->list()` (cursor-paginated, filter by `origin_id`), and `paymentUrl` on orders and hosted pages.
- `payments()->increment()` (raise an authorization) and partial refunds: `refund($token, $amount, $bridgeOptions)`.
- `cards()->verify()`, `cards()->findRequest()` and `cards()->delete()`.
- Events: `PaymentIncremented`, `CardVerified`, `CardDeleted`. `PaymentRefunded` gained `$amount`.
- v2 request fields: `shipping`, `description`, `metadata`, `sendReceiptEmail`, `settlementCountry`,
  `merchantDescriptorOverride`, `subscriptionInstructions.recurringEndDate`, and `bridge` (`BridgePaymentData`).
- DTOs `OrderSubscriptionData`, `LineItemData`, `TransactionData`, `BridgeRefundOptionsData`, `config('dimepay.payment_page_urls')`.
- `DimePay::webhooks()`: register/list/update/delete endpoints, rotate secret, list event types,
  list/retrieve/replay events (`WebhookService`).
- `php artisan dimepay:webhook:register`: registers the endpoint and prints the signing secret once.
- `php artisan dimepay:ping`: checks that DimePay is reachable and that it accepts your keys, and explains a 401
  (mismatched pair, or a key from the other environment) or 403 (missing `payment` scope). `dimepay:install`
  suggests running it once the keys are in `.env`.
- `DimePay::ping()` / `DimePayClientInterface::ping()`: `GET /ping`, sent without keys.
- `DimePayWebhook` (parsed delivery), `WebhookEventType` enum (46 types), per-type events `dimepay-webhooks::<type>`.
- Webhook dedup on `event_id`; a replay of an event that failed to process is processed again.
- `webhook.previous_secret` for zero-downtime secret rotation; `WebhookSecretResolver` contract for multi-tenant apps.
- `CursorPage` for v2 list responses, with `nextPage()` (same filters) and `autoPaging()` (a `LazyCollection`
  that fetches each later page only when iteration reaches it).
- `DimePayCardException` (402); `getErrorType()` / `getParam()` on exceptions.
- `phpstan.neon` (Larastan, level 5, `src`): run `vendor/bin/phpstan analyse`.
- `DimePayRequestFailed` is now dispatched (by the client). It was documented before but never fired.

### Changed
- **Breaking:** orders, hosted pages, payments and card tokenization call API v2 (`/card-request` became
  `/card-tokenization`). Request DTOs build their bodies with `toPayload()`, which sends v2's exact keys.
- **Breaking:** response DTOs follow v2: `OrderResponseData` (`token`, `status`, `lineItems`, `subscription`,
  `reference`, `paymentUrl`, …), `HostedPageResponseData` (`token`, `checkoutUrl`, `paymentUrl`),
  `PaymentResponseData` (`token`, `authorized`, `fees`, `referenceTransactionId`, …), `CardRequestResponseData`
  and `CardData`. Fields v2 does not return were removed.
- **Breaking:** `OrderItemData` needs only `name` and `price`; `PersonData` fields are all optional.
- **Breaking:** `DimePayV2Client` / `DimePayV2ClientInterface` were renamed `DimePayClient` / `DimePayClientInterface`.
- **Breaking:** the webhook route rejects unsigned deliveries, including v1 per-order `webhook_url` callbacks.
- **Breaking:** `DimePayWebhookReceived` is constructed from a `DimePayWebhook`. `$type` now comes from
  `event_type` and `$payload` is still the full body; the parsed delivery is on `$webhook`.
- The webhook route no longer needs a `dimepay` entry in `config/webhook-client.php`; one you define still takes precedence.
  `dimepay:install` no longer publishes that file (spatie's default entry in it breaks spatie's config repository).
- Webhook payloads are stored from the raw body, so TrimStrings / ConvertEmptyStringsToNull no longer alter them.

### Removed
- The v1 transport (JWT-wrapped bodies, `client_key` header, `{ statusCode, body }` envelope) and `v2_base_urls`.
- `JwtSigner::signString()` (v1 only). `DimePay::jwt()->sign()` remains, for Dime Web SDK 2.x order claims.
- v1-only DTOs: `CreateOrderResponseData`, `SplitData`, `PaymentParamsData`, `PaymentRequestData`,
  `TransactionInputData`, `AddressData`, `CustomerData`, `SelectedOptionData`, `TaxData`.
- `webhook.tolerance`. It was never enforced, and v2 signs no timestamp: retries keep the original `occurred_at`
  for about 3 days, so a time window would reject legitimate retries. Duplicates are handled by `event_id` instead.

### Fixed
- The v1 client retried every request on a 5xx, including sales, auths and refunds, which could charge twice.
  The client now never retries them.
- CardData now accepts partial responses from GET /cards/{cardRequestToken} — five identity/state fields made nullable.
- `DimePayException` has a final constructor, so `fromResponse()` / `fromApiError()` are safe on every subclass.

## [1.0.0] - 2025-03-17

### Added
- Initial release
- `OrderService` — create and retrieve orders
- `PaymentService` — hosted page, auth, sale, capture, void, refund
- `CardService` — card tokenization request and retrieval
- `JwtSigner` — server-side JWT signing for all API payloads
- `DimePayClient` — HTTP client with `client_key` auth, retries, logging
- Full exception hierarchy — `DimePayAuthException`, `DimePayValidationException`, `DimePayNotFoundException`, `DimePayServerException`
- Dime Bridge support — split payments across multiple merchants
- Recurring/subscription support via `is_subscription` and `subscription_instructions`
- Webhook handling via `spatie/laravel-webhook-client` — queued processing, DB storage, signature verification stub
- Laravel events — `OrderCreated`, `PaymentAuthorized`, `PaymentSaleProcessed`, `PaymentCaptured`, `PaymentVoided`, `PaymentRefunded`, `HostedPaymentPageCreated`, `CardTokenRequested`, `DimePayWebhookReceived`, `DimePayRequestFailed`
- `DimePayManager` with `withConfig()` for multi-tenant support
- `DimePay` facade
- `dimepay:install` Artisan command
- Full test suite with Pest — 58 passing tests
- GitHub Actions CI across PHP 8.2/8.3 and Laravel 10/11/12

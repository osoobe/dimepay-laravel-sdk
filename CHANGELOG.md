# Changelog

All notable changes to `osoobe/dimepay-laravel-sdk` will be documented here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.0.0] - 2026-12-07

The SDK now uses DimePay API v2. This is a breaking release (2.0.0).

### Upgrading
- **Laravel:** 2.0 needs Laravel 12 or 13 (13 needs PHP 8.3+). Apps on Laravel 10 or 11 stay on 1.x.
- **Config:** `base_urls` now point to `/dapi/v2`. Republish the config
  (`php artisan vendor:publish --tag=dimepay-config --force`) or update `base_urls`, and check
  `DIMEPAY_PRODUCTION_URL` / `DIMEPAY_SANDBOX_URL`.
- **Webhooks:** register an endpoint with `php artisan dimepay:webhook:register` and set `DIMEPAY_WEBHOOK_SECRET`.
  Orders no longer take a `webhookUrl`.
- **Orders:** `id` must be a UUID. Redirect to `$order->paymentUrl` (was `orderUrl`). `ipAddress`, `webhookUrl`,
  `fulfilled`, `taxes` and `split` were removed from `CreateOrderData`.
- **Charges:** `DirectPaymentData` takes `cardToken` instead of `paymentParams`. Pass `$payment->token` (was `id`)
  to capture, void, refund and increment.
- **Cards:** `CardRequestData` requires `webhookUrl`. Call `cards()->verify()` before `find()`.
- **Dime Bridge:** replace `split` with `bridge: new BridgePaymentData(...)`.

### Security
- Webhook signatures are now verified. Previously every request was accepted. With no secret set, all webhooks are
  rejected.
- A delivery with a missing or wrong signature gets `403` and a warning in the log, not a `500` reported as an
  exception. DimePay retries it either way.
- Sales, auths, orders, hosted pages and refunds are never retried automatically.
- Webhook secrets and card details are redacted from logs and from `DimePayRequestFailed`.

### Added
- `DimePay::transactions()` with `list()` and `find()`.
- `orders()->list()`.
- `payments()->increment()` and partial refunds.
- `cards()->verify()`, `cards()->findRequest()` and `cards()->delete()`.
- `DimePay::webhooks()` to manage endpoints, rotate the secret, and list or replay events.
- `dimepay:webhook:register` and `dimepay:ping` commands.
- `DimePay::ping()`.
- `nextPage()` and `autoPaging()` on list results.
- `paymentUrl` on orders and hosted pages.
- Webhook event classes per type (`dimepay-webhooks::<type>`), the `WebhookEventType` enum and `DimePayWebhook`.
- Duplicate webhooks are ignored (by `event_id`).
- `webhook.previous_secret` for rotating the webhook secret, and `WebhookSecretResolver` for multi-tenant apps.
- Order fields: `shipping`, `description`, `metadata`, `sendReceiptEmail`, `settlementCountry`,
  `merchantDescriptorOverride`, `subscriptionInstructions.recurringEndDate` and `bridge`.
- Events: `PaymentIncremented`, `CardVerified`, `CardDeleted`. `PaymentRefunded` now includes `$amount`.
- `DimePayCardException` for declines (402), and `getErrorType()` / `getParam()` on all exceptions.
- Card payments guide: `docs/CARD-PAYMENTS.md`.
- Docs for the two `expired` flags. `CardRequestResponseData::$expired`, and `card.expired` in the
  `card_request.succeeded` webhook, mean the request is closed, not that the card has expired: read `cardExpiry`.
  `CardData::$expired` is the card's own flag.
- Larastan config (`phpstan.neon`).

### Changed
- **Breaking:** requires Laravel 12 or 13. Laravel 10 and 11 are no longer supported: they get no security fixes,
  and Composer refuses to install them by default. Laravel 13 is tested in CI.
- **Breaking:** all requests go to API v2.
- **Breaking:** response DTOs match v2. Fields v2 doesn't return were removed.
- **Breaking:** `OrderItemData` only requires `name` and `price`. All `PersonData` fields are optional.
- **Breaking:** unsigned webhooks are rejected, including v1 per-order callbacks.
- **Breaking:** `/dimepay/callback` returns `status`, `order_id`, `origin_id` and `transaction_id` instead of `token`.
- **Breaking:** `DimePayWebhookReceived` takes a `DimePayWebhook`. `$type` comes from `event_type`.
- The webhook route no longer needs a `dimepay` entry in `config/webhook-client.php`.
  `dimepay:install` no longer publishes that file.
- Webhook payloads are stored exactly as received.

### Removed
- API v1 support.
- `JwtSigner::signString()`. `DimePay::jwt()->sign()` remains for Dime Web SDK order claims.
- v1-only DTOs: `CreateOrderResponseData`, `SplitData`, `PaymentParamsData`, `PaymentRequestData`,
  `TransactionInputData`, `AddressData`, `CustomerData`, `SelectedOptionData`, `TaxData`.
- `webhook.tolerance`. It was never enforced.

### Fixed
- `DimePayRequestFailed` is now dispatched.
- `CardData` accepts partial responses from `GET /cards/{token}`.
- `DimePayException::fromResponse()` works on every exception subclass.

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

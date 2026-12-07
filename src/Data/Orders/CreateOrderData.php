<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Orders;

use Osoobe\DimePay\Data\Shared\BridgePaymentData;
use Osoobe\DimePay\Data\Shared\PersonData;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Body for `POST /orders` and `POST /payments/hosted-page` (v2 `CreateOrderRequest`).
 *
 * Amounts are in the currency's major unit (`1100` JMD, `11.50` USD).
 * `total` must be at least 200 JMD or 1 USD.
 */
final class CreateOrderData extends Data
{
    public function __construct(
        /** Your id for the order. DimePay requires a UUID, and does not reject a repeated one: send a new id for every order. */
        public string $id,
        /** The amount to charge. DimePay does not check it against subtotal + tax + shipping − discount. */
        public float $total,
        public float $subtotal,
        /** USD, JMD, GBP, EUR, TTD, BBD, XCD, GYD or SRD. */
        public string $currency,
        /** The buyer's email address. */
        public string $email,
        /** Your reconciliation reference. Stored, but not returned on the order and not filterable. */
        public string $referenceTransactionId,
        public float $tax = 0,
        public float $shipping = 0,
        public float $discount = 0,
        public ?string $description = null,
        /** Line items shown on the checkout page: OrderItemData objects, or arrays of their fields. */
        #[DataCollectionOf(OrderItemData::class)]
        public array $items = [],
        public ?PersonData $billingPerson = null,
        public ?PersonData $shippingPerson = null,
        /** Stored as the order's notes (max 1000 characters). DimePay defaults it to your order id. */
        public ?string $orderComments = null,
        /** Bill this order on a recurring schedule. Needs `tokenize`, `subscriptionInstructions` and a billing or shipping person. */
        public bool $isSubscription = false,
        public ?SubscriptionInstructionsData $subscriptionInstructions = null,
        /** Store the card for future charges. Required for subscriptions. */
        public bool $tokenize = false,
        /** Have DimePay email the buyer a receipt when the payment succeeds. */
        public bool $sendReceiptEmail = false,
        /** Dime Bridge: take this payment for one of your linked merchants. */
        public ?BridgePaymentData $bridge = null,
        /** ISO 3166-1 alpha-2/alpha-3 code or English name. Selects the processing configuration. */
        public ?string $settlementCountry = null,
        /** The name on the buyer's card statement (max 255 characters). */
        public ?string $merchantDescriptorOverride = null,
        /** Where DimePay sends the buyer after payment. */
        public ?string $redirectUrl = null,
        /** Your cart URL, echoed back as `checkoutUrl`. It is not the payment page. */
        public ?string $checkoutUrl = null,
        /** Your own key-value data, returned as `metadata` on every order response. */
        public ?array $metadata = null,
    ) {}

    /**
     * The request body, with v2's exact keys. v2 mixes camelCase
     * (`referenceTransactionId`, `billingPerson`) and snake_case
     * (`is_subscription`, `settlement_country`).
     */
    public function toPayload(): array
    {
        return array_filter([
            'id' => $this->id,
            'currency' => $this->currency,
            'subtotal' => $this->subtotal,
            'total' => $this->total,
            'tax' => $this->tax,
            'shipping' => $this->shipping,
            'discount' => $this->discount,
            'email' => $this->email,
            'referenceTransactionId' => $this->referenceTransactionId,
            'description' => $this->description,
            'items' => OrderItemData::payloadList($this->items),
            'billingPerson' => $this->billingPerson?->toPayload(),
            'shippingPerson' => $this->shippingPerson?->toPayload(),
            'orderComments' => $this->orderComments,
            'is_subscription' => $this->isSubscription,
            'subscription_instructions' => $this->subscriptionInstructions?->toPayload(),
            'tokenize' => $this->tokenize,
            'send_receipt_email' => $this->sendReceiptEmail,
            'bridge' => $this->bridge?->toPayload(),
            'settlement_country' => $this->settlementCountry,
            'merchant_descriptor_override' => $this->merchantDescriptorOverride,
            'redirectUrl' => $this->redirectUrl,
            'checkoutUrl' => $this->checkoutUrl,
            'metadata' => $this->metadata ?: null,
        ], fn ($value) => $value !== null);
    }
}

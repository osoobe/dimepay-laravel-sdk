<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Payments;

use Osoobe\DimePay\Data\Orders\OrderItemData;
use Osoobe\DimePay\Data\Shared\BridgePaymentData;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Body for `POST /payments/sale` and `POST /payments/auth` (v2 `ChargeRequest`):
 * charge a stored card with the buyer not present.
 *
 * Amounts are in the currency's major unit. Sale and auth have no minimum total.
 */
final class DirectPaymentData extends Data
{
    public function __construct(
        /** Your id for the order this charge creates (up to 100 characters). Matched by `orders()->list(['origin_id' => …])`. */
        public string $id,
        /** The card token (`card_…`) from `DimePay::cards()->find()`. Sent as `token`. Not the tokenization request's token. */
        public string $cardToken,
        public float $total,
        public float $subtotal,
        /** USD, JMD, GBP, EUR, TTD, BBD, XCD, GYD or SRD. */
        public string $currency,
        public string $email,
        /** The buyer's IP address, required by the processor for risk scoring. */
        public string $ipAddress,
        public string $referenceTransactionId,
        public float $tax = 0,
        public float $discount = 0,
        public ?string $orderComments = null,
        /** Line items recorded on the order: OrderItemData objects, or arrays of their fields. */
        #[DataCollectionOf(OrderItemData::class)]
        public array $items = [],
        /** Your own key-value data, stored on the order this charge creates. */
        public ?array $metadata = null,
        /** Dime Bridge: take this payment for one of your linked merchants. */
        public ?BridgePaymentData $bridge = null,
        public ?string $settlementCountry = null,
        public ?string $merchantDescriptorOverride = null,
        public bool $sendReceiptEmail = false,
    ) {}

    public function toPayload(): array
    {
        return array_filter([
            'token' => $this->cardToken,
            'id' => $this->id,
            'currency' => $this->currency,
            'subtotal' => $this->subtotal,
            'total' => $this->total,
            'tax' => $this->tax,
            'discount' => $this->discount,
            'email' => $this->email,
            'ipAddress' => $this->ipAddress,
            'referenceTransactionId' => $this->referenceTransactionId,
            'orderComments' => $this->orderComments,
            'metadata' => $this->metadata ?: null,
            'items' => OrderItemData::payloadList($this->items),
            'bridge' => $this->bridge?->toPayload(),
            'settlement_country' => $this->settlementCountry,
            'merchant_descriptor_override' => $this->merchantDescriptorOverride,
            'send_receipt_email' => $this->sendReceiptEmail,
        ], fn ($value) => $value !== null);
    }
}

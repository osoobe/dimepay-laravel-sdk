<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Shared;

use Spatie\LaravelData\Data;

/**
 * Dime Bridge: take an order or charge for one of your linked merchants (v2 `BridgePayment`).
 *
 * Send `fee` or `amount`, not both. Amounts are in the currency's major unit.
 */
final class BridgePaymentData extends Data
{
    public const MARKETPLACE = 'marketplace';

    public const LINKED_MERCHANT = 'linked_merchant';

    public function __construct(
        /** The linked merchant's token (`brm_…`). A database id is rejected. */
        public string $destination,
        /**
         * `marketplace` (DimePay's default): you are the merchant of record, pay the processing fee and carry chargebacks.
         * `linked_merchant`: the linked merchant is, and the charge runs under its processor profile and descriptor.
         */
        public ?string $merchantOfRecord = null,
        /** What you keep. */
        public ?float $fee = null,
        /** `marketplace` only: exactly what the linked merchant receives. */
        public ?float $amount = null,
    ) {}

    public function toPayload(): array
    {
        return array_filter([
            'destination' => $this->destination,
            'merchant_of_record' => $this->merchantOfRecord,
            'fee' => $this->fee,
            'amount' => $this->amount,
        ], fn ($value) => $value !== null);
    }
}

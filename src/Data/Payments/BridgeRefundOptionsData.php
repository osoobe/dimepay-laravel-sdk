<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Payments;

use Spatie\LaravelData\Data;

/**
 * Dime Bridge only: who funds a partial refund (v2 `BridgeRefundOptions`).
 */
final class BridgeRefundOptionsData extends Data
{
    public function __construct(
        /** Marketplace is merchant of record only. The linked merchant funds this partial refund, up to what it received. */
        public ?bool $refundFromLinkedAccount = null,
        /** The marketplace also gives back its share of this partial refund. */
        public ?bool $refundBridgeFee = null,
    ) {}

    public function toPayload(): array
    {
        return array_filter([
            'refund_from_linked_account' => $this->refundFromLinkedAccount,
            'refund_bridge_fee' => $this->refundBridgeFee,
        ], fn ($value) => $value !== null);
    }
}

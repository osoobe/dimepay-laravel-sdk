<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Osoobe\DimePay\Data\Payments\PaymentResponseData;

class PaymentRefunded
{
    use Dispatchable;

    public function __construct(
        /** The token of the transaction that was refunded. */
        public readonly string $transactionId,
        /** The new refund transaction (status REFUND or PARTIAL_REFUND). */
        public readonly PaymentResponseData $response,
        /** The amount requested, or null for a refund of everything not yet refunded. */
        public readonly ?float $amount = null,
    ) {}
}

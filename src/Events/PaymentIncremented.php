<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Osoobe\DimePay\Data\Payments\PaymentResponseData;

class PaymentIncremented
{
    use Dispatchable;

    public function __construct(
        public readonly string $transactionId,
        /** The amount added to the authorization, not the new total. */
        public readonly float $amount,
        public readonly PaymentResponseData $response,
    ) {}
}

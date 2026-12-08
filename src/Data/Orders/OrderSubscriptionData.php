<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Orders;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * The billing schedule of a recurring order (v2 `OrderSubscription`).
 */
#[MapInputName(SnakeCaseMapper::class)]
final class OrderSubscriptionData extends Data
{
    public function __construct(
        /** WEEKLY, MONTHLY or YEARLY. */
        public ?string $frequency = null,
        /** Charges remaining after this order. Null when it runs until cancelled. */
        public ?int $billingCycles = null,
        /** CANCEL runs until cancelled; CYCLE stops after `billingCycles`. */
        public ?string $endType = null,
    ) {}
}

<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Orders;

use Spatie\LaravelData\Data;

/**
 * The billing schedule for an order with `isSubscription` (v2 `SubscriptionInstructions`).
 */
final class SubscriptionInstructionsData extends Data
{
    public function __construct(
        /** WEEKLY, MONTHLY or YEARLY. Daily billing is not supported. */
        public string $recurringFrequency,
        /** Total number of charges, including this order. Null bills until cancelled. */
        public ?int $billingCycles = null,
        /** ISO 8601 date-time when rebilling stops. Null for no fixed end date. */
        public ?string $recurringEndDate = null,
    ) {}

    public function toPayload(): array
    {
        return array_filter([
            'recurring_frequency' => $this->recurringFrequency,
            'billing_cycles' => $this->billingCycles,
            'recurring_end_date' => $this->recurringEndDate,
        ], fn ($value) => $value !== null);
    }
}

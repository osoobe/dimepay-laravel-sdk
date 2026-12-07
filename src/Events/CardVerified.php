<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Osoobe\DimePay\Data\Cards\CardData;

class CardVerified
{
    use Dispatchable;

    public function __construct(
        public readonly string $cardRequestToken,
        public readonly CardData $card,
    ) {}
}

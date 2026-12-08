<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Orders;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A line item on a returned order (v2 `LineItem`).
 */
#[MapInputName(SnakeCaseMapper::class)]
final class LineItemData extends Data
{
    public function __construct(
        public ?string $name = null,
        /** The `id` you sent on the item. */
        public ?string $externalId = null,
        public ?string $sku = null,
        public ?int $quantity = null,
        public ?float $unitAmount = null,
        public ?string $description = null,
        public ?string $imageUrl = null,
    ) {}
}

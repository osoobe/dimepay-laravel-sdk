<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Orders;

use Spatie\LaravelData\Data;

/**
 * A line item sent with an order or a charge (v2 `LineItemInput`).
 */
final class OrderItemData extends Data
{
    public function __construct(
        public string $name,
        /** Unit price, in the currency's major unit. */
        public float $price,
        public int $quantity = 1,
        /** Your own identifier for the item, returned as `externalId`. */
        public ?string $id = null,
        public ?string $sku = null,
        /** Returned as `description` on the order's line items. */
        public ?string $shortDescription = null,
        public ?string $imageUrl = null,
    ) {}

    public function toPayload(): array
    {
        return array_filter([
            'id' => $this->id,
            'name' => $this->name,
            'price' => $this->price,
            'quantity' => $this->quantity,
            'sku' => $this->sku,
            'shortDescription' => $this->shortDescription,
            'imageUrl' => $this->imageUrl,
        ], fn ($value) => $value !== null);
    }

    /**
     * @param  array<int, self|array>  $items
     * @return array<int, array>|null null when there are no items, so the key is left out
     */
    public static function payloadList(array $items): ?array
    {
        if ($items === []) {
            return null;
        }

        return array_values(array_map(
            fn (self|array $item) => ($item instanceof self ? $item : self::from($item))->toPayload(),
            $items,
        ));
    }
}

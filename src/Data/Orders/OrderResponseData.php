<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Orders;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * An order (v2 `Order`), as returned by `POST /orders`, `GET /orders` and `GET /orders/{token}`.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class OrderResponseData extends Data
{
    public function __construct(
        /** Identifies the order (`ord_…`). Use it with `find()` and in the payment page URL. */
        public string $token,
        /** PENDING, COMPLETE, FAILED or CANCELLED. */
        public ?string $status = null,
        public ?string $currency = null,
        public ?float $subtotal = null,
        public ?float $total = null,
        public ?float $tax = null,
        public ?float $shipping = null,
        public ?float $tip = null,
        public ?string $email = null,
        /** The attached customer's token, when there is one. */
        public ?string $customer = null,
        public ?string $notes = null,
        public ?bool $fulfilled = null,
        public ?bool $recurring = null,
        public ?OrderSubscriptionData $subscription = null,
        #[DataCollectionOf(LineItemData::class)]
        public ?array $lineItems = null,
        /** The `id` you sent when creating the order. */
        public ?string $reference = null,
        /** Your cart URL if you sent one. Not the payment page: use `paymentUrl`. */
        public ?string $checkoutUrl = null,
        public ?array $metadata = null,
        /** Country the payment settles in. Null means the merchant's own country. */
        public ?string $settlementCountry = null,
        /** Dime Bridge breakdown, or null when this is not a Bridge payment. */
        public ?array $bridge = null,
        public ?string $createdAt = null,
        public ?string $updatedAt = null,
        /** Set by the SDK: the Dime-hosted page where the buyer pays this order. */
        public ?string $paymentUrl = null,
    ) {}
}

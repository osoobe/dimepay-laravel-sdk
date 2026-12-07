<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Payments;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * The order created by `POST /payments/hosted-page` (v2 `HostedPageResult`).
 *
 * Redirect the buyer to `paymentUrl`.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class HostedPageResponseData extends Data
{
    public function __construct(
        /** The order's token (`ord_…`). */
        public string $token,
        public ?string $currency = null,
        /** Your cart URL if you sent `checkoutUrl`, otherwise the payment page. Prefer `paymentUrl`. */
        public ?string $checkoutUrl = null,
        public ?string $createdAt = null,
        /** Set by the SDK: the Dime-hosted page where the buyer pays this order. */
        public ?string $paymentUrl = null,
    ) {}
}

<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Cards;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A stored card (v2 `Card`), as returned by `GET /cards/{token}` and `PUT /card-tokenization/verify`.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class CardData extends Data
{
    public function __construct(
        /** The card token (`crd_…`): pass it as `cardToken` to `payments()->sale()` / `authorize()`. */
        public ?string $token = null,
        /** The tokenization request this card came from. Not accepted by the payment endpoints. */
        public ?string $cardRequestToken = null,
        /** The `id` you sent when opening the request. */
        public ?string $referenceId = null,
        public ?string $lastFourDigits = null,
        public ?string $cardScheme = null,
        public ?string $cardExpiry = null,
        public ?string $currency = null,
        /**
         * Whether the card itself has expired. Not the same as `expired` in the `card_request.succeeded`
         * webhook, which belongs to the request (see `CardRequestResponseData::$expired`).
         */
        public ?bool $expired = null,
        public ?array $metadata = null,
    ) {}
}

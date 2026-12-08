<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Cards;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A tokenization request (v2 `CardRequest`), as returned by `POST /card-tokenization`
 * and `GET /card-tokenization/{token}`.
 *
 * It never carries the card token: get that from `DimePay::cards()->find()` once verified.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class CardRequestResponseData extends Data
{
    public function __construct(
        /** The tokenization request's token. Use it to verify, find and delete the card. */
        public string $token,
        /**
         * STARTED: card not yet entered. VERIFICATION: the verification charge was placed,
         * waiting for `verify()`. SUCCESS: verified. FAILED: closed; open a new request.
         */
        public ?string $status = null,
        public ?string $currency = null,
        public ?int $verificationAttempts = null,
        public ?string $lastFourDigits = null,
        public ?string $cardScheme = null,
        public ?string $cardExpiry = null,
        /**
         * Whether this request is closed: `true` once it has succeeded or failed. It says nothing about the
         * card (a 12/29 card's request reads `true` once verified): read `cardExpiry` for that. The
         * `card_request.succeeded` webhook's `card.expired` is this flag too.
         */
        public ?bool $expired = null,
        public ?array $metadata = null,
        public ?string $createdAt = null,
        /** Only on create: the hosted page where the customer enters their card. */
        public ?string $cardUrl = null,
    ) {}
}

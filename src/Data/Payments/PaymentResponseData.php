<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Payments;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * The transaction returned by sale, auth, increment, capture, void and refund (v2 `PaymentResult`).
 *
 * A decline is not returned here: it throws `DimePayCardException` (HTTP 402).
 */
#[MapInputName(SnakeCaseMapper::class)]
final class PaymentResponseData extends Data
{
    public function __construct(
        /** Identifies the transaction (`txn_…`). Pass it to capture, void, refund and increment. */
        public string $token,
        /** COMPLETE after a sale or capture; AUTHORISED after an auth; REFUND / PARTIAL_REFUND on a refund. */
        public ?string $status = null,
        public ?bool $authorized = null,
        public ?string $currency = null,
        public ?float $amount = null,
        /** Total processing fee, in the currency's major unit. */
        public ?float $fees = null,
        public ?string $errorCode = null,
        public ?string $errorMessage = null,
        /** On a refund, capture or void: the original transaction's token. */
        public ?string $referenceTransactionId = null,
        public ?string $lastFourDigits = null,
        public ?string $cardScheme = null,
        public ?array $order = null,
        /** On a refund: what the refund cost you. */
        public ?array $refundFees = null,
        /** Set only when a USD-preferred payment was switched to USD. */
        public ?array $usdConversion = null,
        /** Dime Bridge breakdown, or null when this is not a Bridge payment. */
        public ?array $bridge = null,
        public ?string $createdAt = null,
    ) {}
}

<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Transactions;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A transaction (v2 `Transaction`), as returned by `GET /transactions` and `GET /transactions/{token}`.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class TransactionData extends Data
{
    public function __construct(
        /** Identifies the transaction (`txn_…`). */
        public string $token,
        /** COMPLETE, FAILED, PENDING, AUTHORISED, VOID, REFUND, PARTIAL_REFUND or ABANDONED. */
        public ?string $status = null,
        public ?string $currency = null,
        /** The amount requested. */
        public ?float $amount = null,
        /** The amount actually settled, after fees and adjustments. */
        public ?float $finalAmount = null,
        public ?float $consumerFee = null,
        public ?float $tipValue = null,
        /** Total processing fee, in the currency's major unit. */
        public ?float $fees = null,
        /** How the payment was taken. */
        public ?string $source = null,
        public ?string $description = null,
        public ?bool $authorized = null,
        public ?bool $captured = null,
        public ?bool $refunded = null,
        public ?bool $voided = null,
        public ?bool $settled = null,
        public ?string $lastFourDigits = null,
        public ?string $cardScheme = null,
        /** The customer's token, when the transaction has a customer. */
        public ?string $customerId = null,
        /** On a refund, capture or void: the original transaction's token. */
        public ?string $referenceTransactionId = null,
        /** The token of the subscription this was billed against. */
        public ?string $subscription = null,
        /** What this transaction settled against: `object`, `token` and `status`. */
        public ?array $entity = null,
        public ?string $errorCode = null,
        public ?string $errorMessage = null,
        public ?array $refundFees = null,
        public ?array $usdConversion = null,
        public ?array $bridge = null,
        public ?string $createdAt = null,
    ) {}
}

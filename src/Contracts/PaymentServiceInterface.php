<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Contracts;

use Osoobe\DimePay\Data\Orders\CreateOrderData;
use Osoobe\DimePay\Data\Payments\BridgeRefundOptionsData;
use Osoobe\DimePay\Data\Payments\DirectPaymentData;
use Osoobe\DimePay\Data\Payments\HostedPageResponseData;
use Osoobe\DimePay\Data\Payments\PaymentResponseData;

/**
 * Card payments. Declines throw `DimePayCardException` (HTTP 402).
 *
 * hostedPage, sale, authorize and refund are not idempotent and are never
 * retried: a retry could charge or refund twice. A `DimePayServerException`
 * from sale or authorize means the outcome is unknown. Check with
 * `DimePay::transactions()->list(['order_id' => $data->id])` before trying again.
 */
interface PaymentServiceInterface
{
    /** Create an order and get the page where the buyer pays it (`paymentUrl`). */
    public function hostedPage(CreateOrderData $data): HostedPageResponseData;

    /** Hold funds on a stored card (status AUTHORISED). Capture or void it later. */
    public function authorize(DirectPaymentData $data): PaymentResponseData;

    /** Charge a stored card in one step (status COMPLETE). */
    public function sale(DirectPaymentData $data): PaymentResponseData;

    /**
     * Raise an authorization by `$amount` (the amount to add, not the new total).
     * A decline leaves the authorization unchanged.
     */
    public function increment(string $transactionId, float $amount): PaymentResponseData;

    /** Capture an authorization in full. Partial capture is not supported. */
    public function capture(string $transactionId): PaymentResponseData;

    /** Release an authorization. A sale or captured auth cannot be voided: refund it. */
    public function void(string $transactionId): PaymentResponseData;

    /**
     * Refund a completed transaction. Omit `$amount` to refund everything not yet refunded.
     * Returns the new refund transaction; its `referenceTransactionId` is the original's token.
     */
    public function refund(string $transactionId, ?float $amount = null, ?BridgeRefundOptionsData $bridge = null): PaymentResponseData;
}

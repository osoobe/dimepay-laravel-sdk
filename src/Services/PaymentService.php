<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Services;

use Osoobe\DimePay\Contracts\DimePayClientInterface;
use Osoobe\DimePay\Contracts\PaymentServiceInterface;
use Osoobe\DimePay\Data\Orders\CreateOrderData;
use Osoobe\DimePay\Data\Payments\BridgeRefundOptionsData;
use Osoobe\DimePay\Data\Payments\DirectPaymentData;
use Osoobe\DimePay\Data\Payments\HostedPageResponseData;
use Osoobe\DimePay\Data\Payments\PaymentResponseData;
use Osoobe\DimePay\Events\HostedPaymentPageCreated;
use Osoobe\DimePay\Events\PaymentAuthorized;
use Osoobe\DimePay\Events\PaymentCaptured;
use Osoobe\DimePay\Events\PaymentIncremented;
use Osoobe\DimePay\Events\PaymentRefunded;
use Osoobe\DimePay\Events\PaymentSaleProcessed;
use Osoobe\DimePay\Events\PaymentVoided;

/**
 * @see https://docs.dimepay.net/apis/v2/dime-v2/payments
 */
class PaymentService implements PaymentServiceInterface
{
    public function __construct(
        private readonly DimePayClientInterface $client,
    ) {}

    public function hostedPage(CreateOrderData $data): HostedPageResponseData
    {
        $response = $this->client->post('/payments/hosted-page', $data->toPayload());

        if (is_string($response['token'] ?? null)) {
            $response['payment_url'] = $this->client->paymentPageUrl($response['token']);
        }

        $result = HostedPageResponseData::from($response);

        event(new HostedPaymentPageCreated($data, $result));

        return $result;
    }

    public function authorize(DirectPaymentData $data): PaymentResponseData
    {
        $result = PaymentResponseData::from($this->client->post('/payments/auth', $data->toPayload()));

        event(new PaymentAuthorized($data, $result));

        return $result;
    }

    public function sale(DirectPaymentData $data): PaymentResponseData
    {
        $result = PaymentResponseData::from($this->client->post('/payments/sale', $data->toPayload()));

        event(new PaymentSaleProcessed($data, $result));

        return $result;
    }

    public function increment(string $transactionId, float $amount): PaymentResponseData
    {
        $result = PaymentResponseData::from($this->client->put('/payments/increment', [
            'transaction_id' => $transactionId,
            'amount' => $amount,
        ]));

        event(new PaymentIncremented($transactionId, $amount, $result));

        return $result;
    }

    public function capture(string $transactionId): PaymentResponseData
    {
        $result = PaymentResponseData::from($this->client->put('/payments/capture', [
            'transaction_id' => $transactionId,
        ]));

        event(new PaymentCaptured($transactionId, $result));

        return $result;
    }

    public function void(string $transactionId): PaymentResponseData
    {
        $result = PaymentResponseData::from($this->client->put('/payments/void', [
            'transaction_id' => $transactionId,
        ]));

        event(new PaymentVoided($transactionId, $result));

        return $result;
    }

    public function refund(string $transactionId, ?float $amount = null, ?BridgeRefundOptionsData $bridge = null): PaymentResponseData
    {
        $result = PaymentResponseData::from($this->client->put('/payments/refund', array_filter([
            'transaction_id' => $transactionId,
            'amount' => $amount,
            'bridge' => $bridge?->toPayload() ?: null,
        ], fn ($value) => $value !== null)));

        event(new PaymentRefunded($transactionId, $result, $amount));

        return $result;
    }
}

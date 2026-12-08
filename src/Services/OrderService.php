<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Services;

use Osoobe\DimePay\Contracts\DimePayClientInterface;
use Osoobe\DimePay\Contracts\OrderServiceInterface;
use Osoobe\DimePay\Data\Orders\CreateOrderData;
use Osoobe\DimePay\Data\Orders\OrderResponseData;
use Osoobe\DimePay\Events\OrderCreated;
use Osoobe\DimePay\Support\CursorPage;

/**
 * @see https://docs.dimepay.net/apis/v2/dime-v2/orders
 */
class OrderService implements OrderServiceInterface
{
    public function __construct(
        private readonly DimePayClientInterface $client,
    ) {}

    public function create(CreateOrderData $data): OrderResponseData
    {
        $result = $this->order($this->client->post('/orders', $data->toPayload()));

        event(new OrderCreated($data, $result));

        return $result;
    }

    public function find(string $token): OrderResponseData
    {
        return $this->order($this->client->get('/orders/'.rawurlencode($token)));
    }

    public function list(array $params = []): CursorPage
    {
        return CursorPage::fromResponse(
            $this->client->get('/orders', $params),
            fn (array $order) => $this->order($order),
            $params,
            fn (array $params) => $this->list($params),
        );
    }

    private function order(array $response): OrderResponseData
    {
        if (is_string($response['token'] ?? null)) {
            $response['payment_url'] = $this->client->paymentPageUrl($response['token']);
        }

        return OrderResponseData::from($response);
    }
}

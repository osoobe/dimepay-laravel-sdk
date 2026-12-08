<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Contracts;

use Osoobe\DimePay\Data\Orders\CreateOrderData;
use Osoobe\DimePay\Data\Orders\OrderResponseData;
use Osoobe\DimePay\Support\CursorPage;

interface OrderServiceInterface
{
    /**
     * Create an order and get the page where the buyer pays it (`paymentUrl`).
     *
     * Not idempotent, so never retried: after a timeout, look for the order with
     * `list(['origin_id' => $data->id])` before creating it again.
     */
    public function create(CreateOrderData $data): OrderResponseData;

    /** @param string $token the order's `ord_…` token, not the id you sent */
    public function find(string $token): OrderResponseData;

    /**
     * Newest first. `nextPage()` on the result fetches the next page with the same filters,
     * and `autoPaging()` walks every page.
     *
     * @param  array{limit?: int, starting_after?: string, ending_before?: string, origin_id?: string, currency?: string, customer_name?: string, include_bridged?: bool}  $params
     * @return CursorPage<OrderResponseData>
     */
    public function list(array $params = []): CursorPage;
}

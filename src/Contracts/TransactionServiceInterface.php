<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Contracts;

use Osoobe\DimePay\Data\Transactions\TransactionData;
use Osoobe\DimePay\Support\CursorPage;

interface TransactionServiceInterface
{
    /**
     * Newest first. An unrecognized filter value is rejected with a `DimePayValidationException`.
     * `nextPage()` on the result fetches the next page with the same filters, and `autoPaging()`
     * walks every page.
     *
     * `order_id` is the id you sent when creating the order or charge: use it to check
     * whether a sale or auth that timed out went through before trying again.
     *
     * @param  array{limit?: int, starting_after?: string, ending_before?: string, status?: string, entity_type?: string, currency?: string, subscription?: string, order_id?: string, customer_name?: string, card_scheme?: string, last_four_digits?: string, include_bridged?: bool}  $params
     * @return CursorPage<TransactionData>
     */
    public function list(array $params = []): CursorPage;

    /** @param string $token the transaction's `txn_…` token */
    public function find(string $token): TransactionData;
}

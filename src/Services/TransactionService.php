<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Services;

use Osoobe\DimePay\Contracts\DimePayClientInterface;
use Osoobe\DimePay\Contracts\TransactionServiceInterface;
use Osoobe\DimePay\Data\Transactions\TransactionData;
use Osoobe\DimePay\Support\CursorPage;

/**
 * @see https://docs.dimepay.net/apis/v2/dime-v2/transactions
 */
class TransactionService implements TransactionServiceInterface
{
    public function __construct(
        private readonly DimePayClientInterface $client,
    ) {}

    public function list(array $params = []): CursorPage
    {
        return CursorPage::fromResponse(
            $this->client->get('/transactions', $params),
            fn (array $transaction) => TransactionData::from($transaction),
            $params,
            fn (array $params) => $this->list($params),
        );
    }

    public function find(string $token): TransactionData
    {
        return TransactionData::from($this->client->get('/transactions/'.rawurlencode($token)));
    }
}

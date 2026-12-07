<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Services;

use Osoobe\DimePay\Contracts\CardServiceInterface;
use Osoobe\DimePay\Contracts\DimePayClientInterface;
use Osoobe\DimePay\Data\Cards\CardData;
use Osoobe\DimePay\Data\Cards\CardRequestData;
use Osoobe\DimePay\Data\Cards\CardRequestResponseData;
use Osoobe\DimePay\Events\CardDeleted;
use Osoobe\DimePay\Events\CardTokenRequested;
use Osoobe\DimePay\Events\CardVerified;

/**
 * @see https://docs.dimepay.net/apis/v2/dime-v2/card-tokenization
 */
class CardService implements CardServiceInterface
{
    public function __construct(
        private readonly DimePayClientInterface $client,
    ) {}

    public function requestToken(CardRequestData $data): CardRequestResponseData
    {
        $result = CardRequestResponseData::from($this->client->post('/card-tokenization', $data->toPayload()));

        event(new CardTokenRequested($data, $result));

        return $result;
    }

    public function findRequest(string $cardRequestToken): CardRequestResponseData
    {
        return CardRequestResponseData::from(
            $this->client->get('/card-tokenization/'.rawurlencode($cardRequestToken)),
        );
    }

    public function verify(string $cardRequestToken, float $value): CardData
    {
        $card = CardData::from($this->client->put('/card-tokenization/verify', [
            'token' => $cardRequestToken,
            'value' => $value,
        ]));

        event(new CardVerified($cardRequestToken, $card));

        return $card;
    }

    public function find(string $cardRequestToken): CardData
    {
        return CardData::from($this->client->get('/cards/'.rawurlencode($cardRequestToken)));
    }

    public function delete(string $cardRequestToken): bool
    {
        $deleted = (bool) ($this->client->delete('/cards/'.rawurlencode($cardRequestToken))['deleted'] ?? false);

        if ($deleted) {
            event(new CardDeleted($cardRequestToken));
        }

        return $deleted;
    }
}

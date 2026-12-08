<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Contracts;

use Osoobe\DimePay\Data\Cards\CardData;
use Osoobe\DimePay\Data\Cards\CardRequestData;
use Osoobe\DimePay\Data\Cards\CardRequestResponseData;

/**
 * Store a card to charge later (`payments()->sale()` / `authorize()`).
 *
 * Flow: requestToken() → send the customer to `cardUrl` → DimePay places a small
 * verification charge → verify() with the amount from their statement → find()
 * returns the card token. Every method below takes the tokenization request's
 * token, never the card token.
 */
interface CardServiceInterface
{
    /** Open a tokenization request. Send the customer to the result's `cardUrl`. */
    public function requestToken(CardRequestData $data): CardRequestResponseData;

    /** The request's status and the card's last four digits. Never the card token. */
    public function findRequest(string $cardRequestToken): CardRequestResponseData;

    /**
     * Submit the verification amount from the customer's statement. A wrong amount throws
     * `DimePayCardException` (param `value`); the third wrong amount closes the request.
     * In sandbox the amount is always 65.
     */
    public function verify(string $cardRequestToken, float $value): CardData;

    /** The stored card, including the card token to charge. Fails until the request is verified. */
    public function find(string $cardRequestToken): CardData;

    /** Delete the stored card. Cannot be undone; fails while an active subscription bills it. */
    public function delete(string $cardRequestToken): bool;
}

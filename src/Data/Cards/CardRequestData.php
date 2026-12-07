<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Cards;

use Spatie\LaravelData\Data;

/**
 * Body for `POST /card-tokenization` (v2 `CreateCardRequest`): open a hosted page
 * where the customer enters a card to store.
 */
final class CardRequestData extends Data
{
    public function __construct(
        /**
         * Required by DimePay: where it POSTs the tokenization result. The same outcome
         * also arrives as signed `card_request.*` events at your registered webhook endpoint.
         */
        public string $webhookUrl,
        /** Your own reference for this request. Returned as `referenceId` on the card. */
        public ?string $id = null,
        /** USD, JMD, GBP, EUR, TTD, BBD, XCD, GYD or SRD. */
        public ?string $currency = null,
        /** Where DimePay sends the customer after they enter their card. */
        public ?string $redirectUrl = null,
        /** Language of the hosted card page, e.g. `en`. */
        public ?string $lang = null,
    ) {}

    public function toPayload(): array
    {
        return array_filter([
            'id' => $this->id,
            'currency' => $this->currency,
            'webhookUrl' => $this->webhookUrl,
            'redirectUrl' => $this->redirectUrl,
            'lang' => $this->lang,
        ], fn ($value) => $value !== null);
    }
}

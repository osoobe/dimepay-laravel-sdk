<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Webhooks;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A recorded event (`whe_…`) from `GET /webhook-events`, with its delivery results.
 *
 * `token` identifies the record in the API (retrieve, replay). `eventId` is
 * the `evt_…` id carried in the delivered body.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class WebhookEventData extends Data
{
    public function __construct(
        public ?string $token,
        public string $eventId,
        public string $eventType,
        public ?string $resourceType = null,
        public ?string $resourceId = null,
        public ?string $occurredAt = null,
        /** @var array<int, WebhookDeliveryData> */
        #[DataCollectionOf(WebhookDeliveryData::class)]
        public array $deliveries = [],
    ) {}
}

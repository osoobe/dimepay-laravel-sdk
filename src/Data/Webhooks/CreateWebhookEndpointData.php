<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Webhooks;

use Osoobe\DimePay\Enums\WebhookEventType;
use Spatie\LaravelData\Data;

/**
 * Body for `POST /webhook-endpoints`.
 */
final class CreateWebhookEndpointData extends Data
{
    public function __construct(
        /** Must be `https://` and resolve to a public address. */
        public string $url,
        public ?string $description = null,
        /** @var array<int, string|WebhookEventType>|null null subscribes to every event */
        public ?array $enabledEvents = null,
    ) {}

    public function toPayload(): array
    {
        return array_filter([
            'url' => $this->url,
            'description' => $this->description,
            'enabled_events' => $this->enabledEvents === null ? null : WebhookEventTypes::normalize($this->enabledEvents),
        ], fn ($value) => $value !== null);
    }
}

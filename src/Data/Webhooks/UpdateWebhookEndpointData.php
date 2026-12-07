<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Webhooks;

use Osoobe\DimePay\Enums\WebhookEventType;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;

/**
 * Body for `PUT /webhook-endpoints/{token}`. Only the fields you pass are sent.
 *
 *     new UpdateWebhookEndpointData(isActive: false);           // pause deliveries
 *     new UpdateWebhookEndpointData(description: null);         // clear the description
 *     new UpdateWebhookEndpointData(enabledEvents: []);         // receive every event
 */
final class UpdateWebhookEndpointData extends Data
{
    public function __construct(
        public string|Optional $url = new Optional,
        public string|null|Optional $description = new Optional,
        public bool|Optional $isActive = new Optional,
        /** @var array<int, string|WebhookEventType>|Optional replaces the list; [] means every event */
        public array|Optional $enabledEvents = new Optional,
    ) {}

    public function toPayload(): array
    {
        $payload = [
            'url' => $this->url,
            'description' => $this->description,
            'is_active' => $this->isActive,
            'enabled_events' => $this->enabledEvents instanceof Optional
                ? $this->enabledEvents
                : WebhookEventTypes::normalize($this->enabledEvents),
        ];

        return array_filter($payload, fn ($value) => !$value instanceof Optional);
    }
}

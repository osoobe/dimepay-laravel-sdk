<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Contracts;

use Osoobe\DimePay\Data\Webhooks\CreateWebhookEndpointData;
use Osoobe\DimePay\Data\Webhooks\UpdateWebhookEndpointData;
use Osoobe\DimePay\Data\Webhooks\WebhookEndpointData;
use Osoobe\DimePay\Data\Webhooks\WebhookEventData;
use Osoobe\DimePay\Enums\WebhookEventType;
use Osoobe\DimePay\Support\CursorPage;

interface WebhookServiceInterface
{
    /** Register a URL. The result carries `signingSecret`, shown only this once. */
    public function createEndpoint(CreateWebhookEndpointData $data): WebhookEndpointData;

    /** @return CursorPage<WebhookEndpointData> */
    public function listEndpoints(): CursorPage;

    public function findEndpoint(string $token): WebhookEndpointData;

    public function updateEndpoint(string $token, UpdateWebhookEndpointData $data): WebhookEndpointData;

    public function deleteEndpoint(string $token): bool;

    /** Replace the signing secret. The result carries the new `signingSecret`, shown only this once. */
    public function rotateSecret(string $token): WebhookEndpointData;

    /** @return array<int, string> */
    public function eventTypes(): array;

    /** @return CursorPage<WebhookEventData> */
    public function listEvents(
        WebhookEventType|string|null $eventType = null,
        ?int $limit = null,
        ?string $startingAfter = null,
        ?string $endingBefore = null,
    ): CursorPage;

    /** @param string $token the event's `whe_…` token, not its `evt_…` event_id */
    public function findEvent(string $token): WebhookEventData;

    /** @param string $token the event's `whe_…` token, not its `evt_…` event_id */
    public function replayEvent(string $token): bool;
}

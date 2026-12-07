<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Services;

use Osoobe\DimePay\Contracts\DimePayClientInterface;
use Osoobe\DimePay\Contracts\WebhookServiceInterface;
use Osoobe\DimePay\Data\Webhooks\CreateWebhookEndpointData;
use Osoobe\DimePay\Data\Webhooks\UpdateWebhookEndpointData;
use Osoobe\DimePay\Data\Webhooks\WebhookEndpointData;
use Osoobe\DimePay\Data\Webhooks\WebhookEventData;
use Osoobe\DimePay\Enums\WebhookEventType;
use Osoobe\DimePay\Support\CursorPage;

/**
 * DimePay v2 webhook endpoints and event log.
 *
 * @see https://docs.dimepay.net/apis/v2/dime-v2/webhooks
 */
class WebhookService implements WebhookServiceInterface
{
    public function __construct(
        private readonly DimePayClientInterface $client,
    ) {}

    public function createEndpoint(CreateWebhookEndpointData $data): WebhookEndpointData
    {
        return WebhookEndpointData::from($this->client->post('/webhook-endpoints', $data->toPayload()));
    }

    public function listEndpoints(): CursorPage
    {
        return CursorPage::fromResponse(
            $this->client->get('/webhook-endpoints'),
            fn (array $item) => WebhookEndpointData::from($item),
        );
    }

    public function findEndpoint(string $token): WebhookEndpointData
    {
        return WebhookEndpointData::from($this->client->get('/webhook-endpoints/'.rawurlencode($token)));
    }

    public function updateEndpoint(string $token, UpdateWebhookEndpointData $data): WebhookEndpointData
    {
        return WebhookEndpointData::from(
            $this->client->put('/webhook-endpoints/'.rawurlencode($token), $data->toPayload()),
        );
    }

    public function deleteEndpoint(string $token): bool
    {
        $response = $this->client->delete('/webhook-endpoints/'.rawurlencode($token));

        return (bool) ($response['deleted'] ?? false);
    }

    public function rotateSecret(string $token): WebhookEndpointData
    {
        return WebhookEndpointData::from(
            $this->client->post('/webhook-endpoints/'.rawurlencode($token).'/rotate-secret'),
        );
    }

    public function eventTypes(): array
    {
        $response = $this->client->get('/webhook-event-types');

        return array_values(array_filter($response['data'] ?? [], 'is_string'));
    }

    public function listEvents(
        WebhookEventType|string|null $eventType = null,
        ?int $limit = null,
        ?string $startingAfter = null,
        ?string $endingBefore = null,
    ): CursorPage {
        $query = array_filter([
            'event_type' => $eventType instanceof WebhookEventType ? $eventType->value : $eventType,
            'limit' => $limit,
            'starting_after' => $startingAfter,
            'ending_before' => $endingBefore,
        ], fn ($value) => $value !== null);

        return CursorPage::fromResponse(
            $this->client->get('/webhook-events', $query),
            fn (array $item) => WebhookEventData::from($item),
            $query,
            fn (array $next) => $this->listEvents($eventType, $limit, $next['starting_after']),
        );
    }

    public function findEvent(string $token): WebhookEventData
    {
        return WebhookEventData::from($this->client->get('/webhook-events/'.rawurlencode($token)));
    }

    public function replayEvent(string $token): bool
    {
        $response = $this->client->post('/webhook-events/'.rawurlencode($token).'/replay');

        return (bool) ($response['replayed'] ?? false);
    }
}

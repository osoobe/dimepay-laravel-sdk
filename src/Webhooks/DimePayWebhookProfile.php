<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Webhooks;

use Illuminate\Http\Request;
use Spatie\WebhookClient\Models\WebhookCall;
use Spatie\WebhookClient\WebhookProfile\WebhookProfile;

/**
 * Drops deliveries whose `event_id` was already received.
 *
 * DimePay re-sends an event when your 2xx arrives late (after 7 seconds) and
 * when a delivery is replayed. Every copy carries the same `event_id`. A
 * duplicate is acknowledged with 2xx but neither stored nor processed again,
 * unless the earlier copy failed to process: then a replay is let through.
 *
 * Runs after signature verification, so the body can be trusted. The
 * `X-Dime-Event-Id` header is not signed and is deliberately ignored.
 */
class DimePayWebhookProfile implements WebhookProfile
{
    public function shouldProcess(Request $request): bool
    {
        $body = json_decode($request->getContent(), true);
        $eventId = is_array($body) ? ($body['event_id'] ?? null) : null;

        if (!is_string($eventId) || $eventId === '') {
            return true;
        }

        return !WebhookCall::query()
            ->where('name', DimePayWebhookConfig::NAME)
            ->where('payload->event_id', $eventId)
            ->whereNull('exception')
            ->exists();
    }
}

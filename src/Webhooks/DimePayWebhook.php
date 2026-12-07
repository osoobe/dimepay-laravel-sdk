<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Webhooks;

use Carbon\CarbonImmutable;
use Osoobe\DimePay\Enums\WebhookEventType;
use Throwable;

/**
 * A verified webhook delivery from DimePay v2.
 *
 *     {
 *       "event_id": "evt_…",            // same on every retry and replay: dedupe on it
 *       "event_type": "payment.succeeded",
 *       "occurred_at": "2026-10-27T15:04:07.112Z",
 *       "owner_type": "merchant",
 *       "owner_id": "m82yalYupLIdpAz",  // your merchant token
 *       "resource_type": "payment",
 *       "resource_id": "txn_20261027_PBFpP02",
 *       "payload": { "transaction": { … } },
 *       "signature_version": "v1"
 *     }
 *
 * Events can arrive out of order and more than once. Read the current state
 * from the API, keyed by `resourceId`, instead of trusting arrival order.
 */
final class DimePayWebhook
{
    public function __construct(
        public readonly ?string $eventId,
        public readonly string $type,
        public readonly ?CarbonImmutable $occurredAt,
        public readonly ?string $ownerId,
        public readonly ?string $resourceType,
        public readonly ?string $resourceId,
        public readonly array $payload,
        public readonly array $raw,
        public readonly ?int $attempt = null,
    ) {}

    /**
     * @param  array  $body  the decoded (and already verified) request body
     * @param  int|null  $attempt  the `X-Dime-Attempt` header: 1 for the first delivery, up to 9
     */
    public static function fromArray(array $body, ?int $attempt = null): self
    {
        return new self(
            eventId: self::string($body['event_id'] ?? null),
            type: self::string($body['event_type'] ?? null) ?? 'unknown',
            occurredAt: self::date($body['occurred_at'] ?? null),
            ownerId: self::string($body['owner_id'] ?? null),
            resourceType: self::string($body['resource_type'] ?? null),
            resourceId: self::string($body['resource_id'] ?? null),
            payload: is_array($body['payload'] ?? null) ? $body['payload'] : [],
            raw: $body,
            attempt: $attempt,
        );
    }

    /**
     * The known event type, or null for a type this SDK version does not list yet.
     */
    public function eventType(): ?WebhookEventType
    {
        return WebhookEventType::tryFrom($this->type);
    }

    public function is(WebhookEventType|string ...$types): bool
    {
        foreach ($types as $type) {
            if (($type instanceof WebhookEventType ? $type->value : $type) === $this->type) {
                return true;
            }
        }

        return false;
    }

    /**
     * Read from `payload` with dot notation, e.g. `get('transaction.token')`.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->payload, $key, $default);
    }

    public function isRetry(): bool
    {
        return $this->attempt !== null && $this->attempt > 1;
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}

<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Webhooks;

use Exception;
use Osoobe\DimePay\Events\DimePayWebhookReceived;
use Spatie\WebhookClient\Jobs\ProcessWebhookJob;
use Throwable;

/**
 * Turns a stored, verified delivery into Laravel events:
 *
 *  - `DimePayWebhookReceived` for every event
 *  - `dimepay-webhooks::<event_type>`, e.g. `dimepay-webhooks::payment.succeeded`,
 *    which also supports wildcards (`dimepay-webhooks::payment.*`)
 *
 * Both receive a `DimePayWebhook`.
 */
class ProcessDimePayWebhookJob extends ProcessWebhookJob
{
    public const EVENT_PREFIX = 'dimepay-webhooks::';

    public function handle(): void
    {
        $webhook = DimePayWebhook::fromArray(
            $this->webhookCall->payload ?? [],
            $this->attempt(),
        );

        event(new DimePayWebhookReceived($webhook));
        event(self::EVENT_PREFIX.$webhook->type, [$webhook]);
    }

    /**
     * Record the failure so that a later replay of this `event_id` is processed
     * again instead of being dropped as a duplicate.
     */
    public function failed(Throwable $exception): void
    {
        $this->webhookCall->saveException(
            $exception instanceof Exception
                ? $exception
                : new Exception($exception->getMessage(), (int) $exception->getCode(), $exception),
        );
    }

    private function attempt(): ?int
    {
        $value = $this->webhookCall->headerBag()->get('x-dime-attempt');

        return is_numeric($value) ? (int) $value : null;
    }
}

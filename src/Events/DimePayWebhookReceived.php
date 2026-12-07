<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Osoobe\DimePay\Webhooks\DimePayWebhook;

/**
 * Fired for every verified, de-duplicated DimePay webhook.
 */
class DimePayWebhookReceived
{
    use Dispatchable;

    /** The event type, e.g. `payment.succeeded`. Same as `$webhook->type`. */
    public readonly string $type;

    /** The full delivery body as received. Same as `$webhook->raw`. */
    public readonly array $payload;

    public function __construct(
        public readonly DimePayWebhook $webhook,
    ) {
        $this->type = $webhook->type;
        $this->payload = $webhook->raw;
    }
}

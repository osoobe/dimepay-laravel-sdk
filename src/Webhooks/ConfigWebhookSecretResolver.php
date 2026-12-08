<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Webhooks;

use Illuminate\Http\Request;
use Osoobe\DimePay\Contracts\WebhookSecretResolver;

/**
 * Reads the webhook signing secret(s) from `config/dimepay.php`.
 */
class ConfigWebhookSecretResolver implements WebhookSecretResolver
{
    public function secrets(Request $request): array
    {
        return array_values(array_filter([
            config('dimepay.webhook.secret'),
            config('dimepay.webhook.previous_secret'),
        ], fn ($secret) => is_string($secret) && $secret !== ''));
    }
}

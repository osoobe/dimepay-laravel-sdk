<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Webhooks;

use Spatie\WebhookClient\WebhookConfig;
use Spatie\WebhookClient\WebhookResponse\DefaultRespondsTo;

/**
 * The spatie/laravel-webhook-client config behind the package's
 * `/dimepay/webhook` route.
 *
 * Works with no setup. To customise it, add an entry named `dimepay` to
 * `config/webhook-client.php`, which then replaces this default entirely.
 * For narrower changes, rebind a class in the container instead
 * (e.g. `WebhookSecretResolver`, `DimePayWebhookProfile`).
 */
final class DimePayWebhookConfig
{
    public const NAME = 'dimepay';

    public static function resolve(): WebhookConfig
    {
        foreach ((array) config('webhook-client.configs', []) as $entry) {
            if (is_array($entry) && ($entry['name'] ?? null) === self::NAME) {
                return new WebhookConfig($entry);
            }
        }

        return self::make();
    }

    public static function make(): WebhookConfig
    {
        return new WebhookConfig([
            'name' => self::NAME,
            // Not read by DimePaySignatureValidator, which asks the WebhookSecretResolver.
            'signing_secret' => (string) config('dimepay.webhook.secret', ''),
            'signature_header_name' => WebhookSignature::HEADER,
            'signature_validator' => DimePaySignatureValidator::class,
            'webhook_profile' => DimePayWebhookProfile::class,
            'webhook_response' => DefaultRespondsTo::class,
            'webhook_model' => DimePayWebhookCall::class,
            'store_headers' => ['X-Dime-Event-Id', 'X-Dime-Event-Type', 'X-Dime-Attempt', 'X-Dime-Signature-Version'],
            'process_webhook_job' => ProcessDimePayWebhookJob::class,
        ]);
    }
}

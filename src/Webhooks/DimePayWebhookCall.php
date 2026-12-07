<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Webhooks;

use Illuminate\Http\Request;
use Spatie\WebhookClient\Models\WebhookCall;
use Spatie\WebhookClient\WebhookConfig;

/**
 * Stores the payload exactly as DimePay signed it.
 *
 * The base model stores `$request->input()`, which Laravel's global
 * TrimStrings / ConvertEmptyStringsToNull middleware have already altered.
 * This model decodes the raw body instead.
 */
class DimePayWebhookCall extends WebhookCall
{
    protected $table = 'webhook_calls';

    public static function storeWebhook(WebhookConfig $config, Request $request): WebhookCall
    {
        $payload = json_decode($request->getContent(), true);

        return static::create([
            'name' => $config->name,
            'url' => $request->fullUrl(),
            'headers' => static::headersToStore($config, $request),
            'payload' => is_array($payload) ? $payload : $request->input(),
            'exception' => null,
        ]);
    }
}

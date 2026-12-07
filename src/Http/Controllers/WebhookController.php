<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Http\Controllers;

use Illuminate\Http\Request;
use Osoobe\DimePay\Webhooks\DimePayWebhookConfig;
use Spatie\WebhookClient\WebhookProcessor;
use Symfony\Component\HttpFoundation\Response;

/**
 * Receives DimePay webhooks: verify signature → dedupe → store → queue.
 *
 * Uses spatie/laravel-webhook-client's processor with the package's own
 * config, rather than spatie's config repository, which fails to build when
 * any entry in config/webhook-client.php is incomplete (as the published
 * default entry is).
 */
class WebhookController
{
    public function __invoke(Request $request): Response
    {
        return (new WebhookProcessor($request, DimePayWebhookConfig::resolve()))->process();
    }
}

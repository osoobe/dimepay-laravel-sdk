<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Osoobe\DimePay\Webhooks\DimePayWebhookConfig;
use Spatie\WebhookClient\Exceptions\InvalidWebhookSignature;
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
        try {
            return (new WebhookProcessor($request, DimePayWebhookConfig::resolve()))->process();
        } catch (InvalidWebhookSignature) {
            // spatie throws this (after firing its InvalidWebhookSignatureEvent) with no HTTP status, which
            // Laravel would answer with 500 and report as an error. DimePay retries any non-2xx, so a
            // delivery rejected over a wrong or missing secret still comes back once the secret is fixed.
            return new JsonResponse(['message' => 'Invalid signature.'], Response::HTTP_FORBIDDEN);
        }
    }
}

<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Webhooks;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Osoobe\DimePay\Contracts\WebhookSecretResolver;
use Spatie\WebhookClient\SignatureValidator\SignatureValidator;
use Spatie\WebhookClient\WebhookConfig;

/**
 * Verifies `X-Dime-Signature: v1=<hex>`: the HMAC-SHA256 of the raw request
 * body, keyed with the endpoint's signing secret.
 *
 * Fails closed: when no secret is configured every delivery is rejected.
 * DimePay keeps retrying for about 3 days, so deliveries are not lost while
 * you fix the configuration.
 */
class DimePaySignatureValidator implements SignatureValidator
{
    public function __construct(
        private readonly WebhookSecretResolver $secrets,
    ) {}

    public function isValid(Request $request, WebhookConfig $config): bool
    {
        $secrets = $this->secrets->secrets($request);

        if ($secrets === []) {
            Log::warning('DimePay webhook rejected: no signing secret is configured. '
                .'Set DIMEPAY_WEBHOOK_SECRET to the signing_secret returned when the endpoint was registered.');

            return false;
        }

        $valid = WebhookSignature::verify(
            $request->getContent(),
            $request->header(WebhookSignature::HEADER),
            $secrets,
        );

        if (!$valid) {
            // The only trace of a rejection (it is answered 403, not reported as an exception): a wrong
            // secret would otherwise go unnoticed while DimePay's retries run out.
            Log::warning('DimePay webhook rejected: the X-Dime-Signature header is missing or does not match the signing secret.', [
                'event_id' => $request->header('X-Dime-Event-Id'),
                'attempt' => $request->header('X-Dime-Attempt'),
            ]);
        }

        return $valid;
    }
}

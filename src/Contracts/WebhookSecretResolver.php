<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Contracts;

use Illuminate\Http\Request;

/**
 * Supplies the signing secret(s) an incoming webhook is verified against.
 *
 * The default implementation reads `dimepay.webhook.secret` and
 * `dimepay.webhook.previous_secret`. Bind your own implementation for
 * multi-tenant apps, where each tenant registered its own endpoint and
 * received its own `signing_secret`:
 *
 *     $this->app->bind(WebhookSecretResolver::class, TenantWebhookSecretResolver::class);
 *
 * You may pick the tenant from the route or from the body's `owner_id`
 * (the merchant token). That is safe because the body must still verify
 * against that tenant's secret. Return ONLY that tenant's secrets: returning
 * every tenant's secrets would let one tenant forge events for another.
 */
interface WebhookSecretResolver
{
    /**
     * @return array<int, string> the current secret, and the previous one while a rotation is in progress
     */
    public function secrets(Request $request): array;
}

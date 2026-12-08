<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Contracts;

/**
 * HTTP transport for DimePay API v2 (`/dapi/v2`).
 *
 * Requests are plain JSON authenticated with `X-Dime-Client` and
 * `Authorization: Bearer`; responses are returned as decoded arrays.
 */
interface DimePayClientInterface
{
    /**
     * @param  array<string, scalar|null>  $query  null values are dropped; booleans are sent as `true` / `false`
     */
    public function get(string $endpoint, array $query = []): array;

    public function post(string $endpoint, array $payload = [], array $headers = []): array;

    public function put(string $endpoint, array $payload = [], array $headers = []): array;

    public function delete(string $endpoint, array $headers = []): array;

    /**
     * `GET /ping`: whether the API is reachable, e.g. `['status' => 'ok', 'version' => 'v2']`.
     * Sends no keys, so it works before they are configured and says nothing about them.
     *
     * @return array{status?: string, version?: string}
     */
    public function ping(): array;

    /**
     * The Dime-hosted page where the buyer pays an order, for the configured environment:
     * `https://pay.dimepay.app/e-order/{token}` (sandbox: `https://pay.sandbox.dimepay.app/…`).
     */
    public function paymentPageUrl(string $orderToken): string;

    public function withConfig(array $config): static;
}

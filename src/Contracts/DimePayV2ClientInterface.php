<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Contracts;

/**
 * HTTP transport for DimePay API v2 (`/dapi/v2`).
 *
 * Requests are plain JSON authenticated with `X-Dime-Client` and
 * `Authorization: Bearer`; responses are returned as decoded arrays.
 */
interface DimePayV2ClientInterface
{
    public function get(string $endpoint, array $query = []): array;

    public function post(string $endpoint, array $payload = [], array $headers = []): array;

    public function put(string $endpoint, array $payload = [], array $headers = []): array;

    public function delete(string $endpoint, array $headers = []): array;

    public function withConfig(array $config): static;
}

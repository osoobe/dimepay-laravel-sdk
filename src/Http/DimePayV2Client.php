<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Http;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Osoobe\DimePay\Contracts\DimePayV2ClientInterface;
use Osoobe\DimePay\Events\DimePayRequestFailed;
use Osoobe\DimePay\Exceptions\DimePayAuthException;
use Osoobe\DimePay\Exceptions\DimePayCardException;
use Osoobe\DimePay\Exceptions\DimePayException;
use Osoobe\DimePay\Exceptions\DimePayNotFoundException;
use Osoobe\DimePay\Exceptions\DimePayServerException;
use Osoobe\DimePay\Exceptions\DimePayValidationException;
use Throwable;

/**
 * Transport for DimePay API v2.
 *
 * Differences from v1 (see https://docs.dimepay.net/apis/v2/dime-v2):
 *  - auth is `X-Dime-Client: <client key>` + `Authorization: Bearer <secret key>`
 *  - bodies are plain JSON (no JWT-signed `data` wrapper)
 *  - responses are the resource itself (no `{ statusCode, body }` envelope)
 *  - errors are `{ "error": { "type", "code", "message", "param" } }`
 *
 * Only GET requests, and requests carrying an `Idempotency-Key`, are retried
 * automatically. DimePay documents POST /orders, POST /payments/sale, /auth,
 * /hosted-page and PUT /payments/refund as NOT idempotent: retrying them
 * after a timeout can create a second charge.
 */
class DimePayV2Client implements DimePayV2ClientInterface
{
    private const DEFAULT_BASE_URLS = [
        'production' => 'https://api.dimepay.app/dapi/v2',
        'sandbox' => 'https://sandbox.api.dimepay.app/dapi/v2',
    ];

    /** Keys whose values are never written to logs or passed to failure listeners. */
    private const REDACTED_KEYS = [
        'signing_secret', 'secret', 'secret_key', 'password',
        'card_number', 'pan', 'cvv', 'cvc', 'cvv2',
    ];

    private array $config;

    public function __construct(array $config = [])
    {
        $this->config = $config ?: (array) config('dimepay');
    }

    public function get(string $endpoint, array $query = []): array
    {
        return $this->send('GET', $endpoint, $query === [] ? [] : ['query' => $query]);
    }

    public function post(string $endpoint, array $payload = [], array $headers = []): array
    {
        return $this->send('POST', $endpoint, $this->body($payload), $headers, $payload);
    }

    public function put(string $endpoint, array $payload = [], array $headers = []): array
    {
        return $this->send('PUT', $endpoint, $this->body($payload), $headers, $payload);
    }

    public function delete(string $endpoint, array $headers = []): array
    {
        return $this->send('DELETE', $endpoint, [], $headers);
    }

    public function withConfig(array $config): static
    {
        $clone = clone $this;
        $clone->config = array_merge($this->config, $config);

        return $clone;
    }

    private function send(string $method, string $endpoint, array $options, array $headers = [], array $payload = []): array
    {
        try {
            $response = $this->makeRequest($method, $headers)->send($method, $this->url($endpoint), $options);
        } catch (ConnectionException $e) {
            $this->fail($endpoint, $payload, new DimePayException(
                'Could not reach DimePay: '.$e->getMessage(), 0, $e,
            ));
        }

        $this->log($method, $endpoint, $response);

        $json = $response->json();

        if ($response->successful()) {
            return is_array($json) ? $json : [];
        }

        $this->fail($endpoint, $payload, $this->exceptionFor($response, is_array($json) ? $json : []));
    }

    /**
     * An empty payload sends no body at all, rather than the JSON `[]`.
     */
    private function body(array $payload): array
    {
        return $payload === [] ? [] : ['json' => $payload];
    }

    private function makeRequest(string $method, array $headers): PendingRequest
    {
        $clientKey = (string) ($this->config['client_key'] ?? '');
        $secretKey = (string) ($this->config['secret_key'] ?? '');

        if ($clientKey === '' || $secretKey === '') {
            throw new DimePayException('DimePay client_key and secret_key must both be set. Check your dimepay config.');
        }

        $request = Http::acceptJson()
            ->asJson()
            ->withHeaders(['X-Dime-Client' => $clientKey] + $headers)
            ->withToken($secretKey)
            ->timeout((int) ($this->config['timeout'] ?? 30));

        if (!$this->isRetryable($method, $headers)) {
            return $request;
        }

        return $request->retry(
            times: max(1, (int) ($this->config['retries'] ?? 2) + 1),
            sleepMilliseconds: (int) ($this->config['retry_delay'] ?? 500),
            when: fn (Throwable $e) => $e instanceof ConnectionException
                || ($e instanceof RequestException && $e->response->serverError()),
            throw: false,
        );
    }

    private function isRetryable(string $method, array $headers): bool
    {
        if ($method === 'GET') {
            return true;
        }

        foreach ($headers as $name => $value) {
            if (strcasecmp((string) $name, 'Idempotency-Key') === 0 && (string) $value !== '') {
                return true;
            }
        }

        return false;
    }

    private function url(string $endpoint): string
    {
        $env = $this->config['environment'] ?? 'sandbox';
        $urls = ($this->config['v2_base_urls'] ?? []) + self::DEFAULT_BASE_URLS;
        $base = $urls[$env] ?? $urls['sandbox'];

        return rtrim($base, '/').'/'.ltrim($endpoint, '/');
    }

    private function exceptionFor(Response $response, array $json): DimePayException
    {
        $status = $response->status();
        $error = is_array($json['error'] ?? null) ? $json['error'] : [];
        $error['message'] ??= $response->reason() ?: 'An unknown error occurred.';

        $class = match (true) {
            $status === 400 => DimePayValidationException::class,
            $status === 401, $status === 403 => DimePayAuthException::class,
            $status === 402 => DimePayCardException::class,
            $status === 404 => DimePayNotFoundException::class,
            $status >= 500 => DimePayServerException::class,
            default => DimePayException::class,
        };

        return $class::fromApiError($status, $error, $this->redact($json));
    }

    private function fail(string $endpoint, array $payload, DimePayException $exception): never
    {
        event(new DimePayRequestFailed($endpoint, $this->redact($payload), $exception));

        throw $exception;
    }

    private function log(string $method, string $endpoint, Response $response): void
    {
        if (!($this->config['logging']['enabled'] ?? false)) {
            return;
        }

        $channel = $this->config['logging']['channel'] ?? 'stack';
        $level = $this->config['logging']['level'] ?? 'debug';
        $body = $response->json();

        Log::channel($channel)->log($level, 'DimePay API v2 Response', [
            'method' => $method,
            'endpoint' => $endpoint,
            'status' => $response->status(),
            'body' => is_array($body) ? $this->redact($body) : $body,
        ]);
    }

    private function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::REDACTED_KEYS, true)) {
                $data[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $data[$key] = $this->redact($value);
            }
        }

        return $data;
    }
}

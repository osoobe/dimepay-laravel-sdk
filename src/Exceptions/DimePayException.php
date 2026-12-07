<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Exceptions;

use Exception;

class DimePayException extends Exception
{
    protected string $errorCode = '';

    protected array $details = [];

    protected int $status = 0;

    /** v2 only: `invalid_request_error`, `card_error`, `idempotency_error` or `api_error`. */
    protected ?string $errorType = null;

    /** v2 only: the request field that caused the failure, when DimePay names one. */
    protected ?string $param = null;

    public static function fromResponse(int $status, string $errorCode, string $message, array $details = []): static
    {
        $instance = new static($message);
        $instance->status = $status;
        $instance->errorCode = $errorCode;
        $instance->details = $details;

        return $instance;
    }

    /**
     * Build from a v2 error body: `{ "error": { "type", "code", "message", "param" } }`.
     */
    public static function fromApiError(int $status, array $error, array $details = []): static
    {
        $instance = static::fromResponse(
            $status,
            (string) ($error['code'] ?? 'unknown_error'),
            (string) ($error['message'] ?? 'An unknown error occurred.'),
            $details,
        );
        $instance->errorType = isset($error['type']) ? (string) $error['type'] : null;
        $instance->param = isset($error['param']) ? (string) $error['param'] : null;

        return $instance;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getDetails(): array
    {
        return $this->details;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getErrorType(): ?string
    {
        return $this->errorType;
    }

    public function getParam(): ?string
    {
        return $this->param;
    }
}

<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Webhooks;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * One event's series of delivery attempts to one endpoint.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class WebhookDeliveryData extends Data
{
    public const STATUS_PENDING = 'PENDING';

    public const STATUS_DELIVERED = 'DELIVERED';

    public const STATUS_FAILED = 'FAILED';

    public function __construct(
        /** The endpoint's `hep_…` token. */
        public ?string $endpointId = null,
        /** PENDING while retries remain, DELIVERED after a 2xx, FAILED after the 9th failure, a replay or pausing the endpoint. */
        public ?string $status = null,
        public int $attemptCount = 0,
        public ?string $lastAttemptAt = null,
        public ?string $nextAttemptAt = null,
        public ?int $lastResponseStatus = null,
        public ?string $lastError = null,
        public ?string $deliveredAt = null,
        /** @var array<int, array{attempt: int, attempted_at: string, response_status: int|null, error: string|null, duration_ms: int|null}> Only on retrieve. */
        public array $attempts = [],
    ) {}
}

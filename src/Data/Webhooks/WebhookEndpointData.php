<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Webhooks;

use Spatie\LaravelData\Attributes\Hidden;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A registered webhook endpoint (`hep_…`).
 *
 * `signingSecret` is set only on the responses to create and rotate-secret.
 * DimePay never shows it again, so store it right away (DIMEPAY_WEBHOOK_SECRET).
 * It is hidden from toArray()/toJson() so it cannot leak through serialization.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class WebhookEndpointData extends Data
{
    public function __construct(
        public string $token,
        public string $url,
        public ?string $description = null,
        public bool $isActive = true,
        /** @var array<int, string>|null null means every event */
        public ?array $enabledEvents = null,
        public ?string $createdAt = null,
        #[Hidden]
        public ?string $signingSecret = null,
    ) {}
}

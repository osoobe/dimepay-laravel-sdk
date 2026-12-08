<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Webhooks;

use Osoobe\DimePay\Enums\WebhookEventType;

/**
 * @internal
 */
final class WebhookEventTypes
{
    /**
     * @param  array<int, string|WebhookEventType>  $types
     * @return array<int, string>
     */
    public static function normalize(array $types): array
    {
        return array_values(array_unique(array_map(
            fn (string|WebhookEventType $type) => $type instanceof WebhookEventType ? $type->value : $type,
            $types,
        )));
    }
}

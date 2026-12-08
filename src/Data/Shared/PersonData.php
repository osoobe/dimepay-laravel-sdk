<?php

declare(strict_types=1);

namespace Osoobe\DimePay\Data\Shared;

use Spatie\LaravelData\Data;

/**
 * A billing or shipping contact on an order (v2 `OrderPerson`).
 */
final class PersonData extends Data
{
    public function __construct(
        public ?string $name = null,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $street = null,
        public ?string $city = null,
        public ?string $stateOrProvinceName = null,
        public ?string $postalCode = null,
        public ?string $countryName = null,
        /** ISO 3166-1 alpha-2, e.g. `JM`. */
        public ?string $countryCode = null,
    ) {}

    public function toPayload(): array
    {
        return array_filter([
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'street' => $this->street,
            'city' => $this->city,
            'stateOrProvinceName' => $this->stateOrProvinceName,
            'postalCode' => $this->postalCode,
            'countryName' => $this->countryName,
            'countryCode' => $this->countryCode,
        ], fn ($value) => $value !== null);
    }
}

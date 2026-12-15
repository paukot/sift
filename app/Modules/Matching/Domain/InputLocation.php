<?php

namespace App\Modules\Matching\Domain;

/**
 * One place of a listing snapshot. A remote pseudo-location without a country
 * is a location whose country is unknown, not a match for any country.
 */
final readonly class InputLocation
{
    public function __construct(
        public ?string $countryCode,
        public bool $isRemote,
    ) {}
}

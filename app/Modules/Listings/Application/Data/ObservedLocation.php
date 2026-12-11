<?php

namespace App\Modules\Listings\Application\Data;

/**
 * One place of an observed listing, as plain values. `kind` is city, country,
 * remote or unknown; `termCode` is the canonical location term (a city, the
 * remote pseudo-location or a country) and null for an unknown place, which
 * keeps its raw text and is never guessed.
 */
final readonly class ObservedLocation
{
    public function __construct(
        public string $kind,
        public string $rawText,
        public ?string $termCode,
        public ?string $country,
        public bool $isRemote,
    ) {}

    /**
     * The shape stored in listing_snapshots.locations.
     *
     * @return array{kind: string, raw: string, city: string|null, country: string|null, remote: bool}
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind,
            'raw' => $this->rawText,
            'city' => $this->kind === 'city' ? $this->termCode : null,
            'country' => $this->country,
            'remote' => $this->isRemote,
        ];
    }
}

<?php

namespace App\Modules\Taxonomy\Application\Data;

use App\Modules\Taxonomy\Domain\LocationKind;

/**
 * One place of a listing. `term` is null for an unknown place, which keeps its
 * raw text. `country` is the ISO code of a known city or country, otherwise
 * null; `isRemote` is true for the remote pseudo-location.
 */
final readonly class NormalizedLocation
{
    public function __construct(
        public LocationKind $kind,
        public string $rawText,
        public ?TermRef $term,
        public ?string $country,
        public bool $isRemote,
        public int $confidence,
    ) {}

    /**
     * @return array{kind: string, raw: string, city: string|null, country: string|null, remote: bool}
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'raw' => $this->rawText,
            'city' => $this->kind === LocationKind::City ? $this->term?->code : null,
            'country' => $this->country,
            'remote' => $this->isRemote,
        ];
    }
}

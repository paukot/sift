<?php

namespace App\Modules\Taxonomy\Application\Data;

use App\Modules\Taxonomy\Domain\WorkMode;

/**
 * The canonical reading of a listing's raw labels.
 *
 * `confidence` is 0-100 per field (keys: role, seniority, work_mode, contract,
 * technology, location); 0 means nothing was mapped. A field that holds a list
 * reports the lowest confidence of its members. `evidence` lists, per field,
 * why each term was chosen. Anything that could not be mapped, or was left
 * unguessed on purpose, is a warning; nothing is invented.
 */
final readonly class NormalizedFacets
{
    public const FIELD_ROLE = 'role';

    public const FIELD_SENIORITY = 'seniority';

    public const FIELD_WORK_MODE = 'work_mode';

    public const FIELD_CONTRACT = 'contract';

    public const FIELD_TECHNOLOGY = 'technology';

    public const FIELD_LOCATION = 'location';

    /**
     * @param  list<TermRef>  $contracts
     * @param  list<NormalizedTechnology>  $technologies
     * @param  list<NormalizedLocation>  $locations
     * @param  array<string, int>  $confidence
     * @param  array<string, list<FacetEvidence>>  $evidence
     * @param  list<NormalizationWarning>  $warnings
     */
    public function __construct(
        public string $normalizedTitle,
        public ?TermRef $role,
        public ?TermRef $seniority,
        public ?WorkMode $workMode,
        public array $contracts,
        public array $technologies,
        public array $locations,
        public array $confidence,
        public array $evidence,
        public array $warnings,
        public string $dictionaryVersion,
        public string $normalizerVersion,
    ) {}

    /**
     * @return list<string>
     */
    public function contractCodes(): array
    {
        return array_map(fn (TermRef $term): string => $term->code, $this->contracts);
    }

    /**
     * @return list<string>
     */
    public function technologyCodes(): array
    {
        return array_map(fn (NormalizedTechnology $technology): string => $technology->term->code, $this->technologies);
    }

    /**
     * @return list<string>
     */
    public function warningCodes(): array
    {
        return array_values(array_unique(array_map(fn (NormalizationWarning $warning): string => $warning->code, $this->warnings)));
    }
}

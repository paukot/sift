<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\TermRequirement;

/**
 * A technology an observed listing mentions: the canonical term code, the raw
 * label it came from, how sure the normalizer was and what it based that on.
 * Boards rarely say whether a skill is required, so the default is `mentioned`.
 */
final readonly class ObservedTechnology
{
    /**
     * @param  array<string, mixed>  $evidence
     */
    public function __construct(
        public string $code,
        public string $rawLabel,
        public int $confidence = 100,
        public string $sourceField = 'technology_field',
        public TermRequirement $requirement = TermRequirement::Mentioned,
        public array $evidence = [],
    ) {}
}

<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\TermRequirement;

/**
 * A technology an observed listing mentions: the canonical term code, the raw
 * label it came from, how sure the normalizer was and what it based that on.
 * The requirement is the level the board states in a structured skills
 * section (required or nice-to-have); a skill the board does not classify is
 * `mentioned`.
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

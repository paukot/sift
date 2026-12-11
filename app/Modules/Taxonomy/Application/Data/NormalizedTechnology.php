<?php

namespace App\Modules\Taxonomy\Application\Data;

/**
 * A technology term with the raw label it was read from and where that label
 * came from (a MatchContext value: a skill field, or the title).
 */
final readonly class NormalizedTechnology
{
    public function __construct(
        public TermRef $term,
        public string $rawLabel,
        public int $confidence,
        public string $sourceField,
    ) {}
}

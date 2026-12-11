<?php

namespace App\Modules\Taxonomy\Application;

use App\Modules\Taxonomy\Domain\AliasMatch;
use App\Modules\Taxonomy\Domain\MatchContext;

/**
 * One alias match together with the raw label it was found in and the
 * confidence the normalizer assigned after its adjustments. Internal to the
 * normalizer.
 *
 * @internal
 */
final readonly class ScannedMatch
{
    public function __construct(
        public AliasMatch $match,
        public string $rawLabel,
        public MatchContext $context,
        public int $confidence,
    ) {}

    public function termCode(): string
    {
        return $this->match->termCode();
    }
}

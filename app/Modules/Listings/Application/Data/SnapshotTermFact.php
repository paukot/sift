<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\TermRelation;
use App\Modules\Listings\Domain\TermRequirement;

/**
 * One term link of a snapshot: which term, how it relates and how strongly the
 * listing asks for it.
 */
final readonly class SnapshotTermFact
{
    public function __construct(
        public string $termId,
        public TermRelation $relation,
        public TermRequirement $requirement,
    ) {}
}

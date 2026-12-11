<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\TermRelation;
use App\Modules\Listings\Domain\TermRequirement;

/**
 * A snapshot_terms row to insert.
 */
final readonly class NewSnapshotTerm
{
    /**
     * @param  array<string, mixed>  $evidence
     */
    public function __construct(
        public string $termId,
        public TermRelation $relation,
        public TermRequirement $requirement,
        public int $confidence,
        public array $evidence = [],
    ) {}
}

<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\TermRelation;
use App\Modules\Listings\Domain\TermRequirement;

final readonly class SnapshotTermDetail
{
    /**
     * @param  array<string, mixed>  $evidence
     */
    public function __construct(
        public string $termId,
        public string $code,
        public string $displayName,
        public TermRelation $relation,
        public TermRequirement $requirement,
        public int $confidence,
        public array $evidence,
    ) {}
}

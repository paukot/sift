<?php

namespace App\Modules\Deduplication\Application\Data;

use App\Modules\Deduplication\Domain\CandidateDecision;
use App\Modules\Deduplication\Domain\ListingPair;

final readonly class NewDedupCandidate
{
    /**
     * @param  array<string, mixed>  $evidence
     */
    public function __construct(
        public string $id,
        public ListingPair $pair,
        public string $ruleVersion,
        public string $inputHash,
        public int $score,
        public CandidateDecision $proposedDecision,
        public array $evidence,
    ) {}
}

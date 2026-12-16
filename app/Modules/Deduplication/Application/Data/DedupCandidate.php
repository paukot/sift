<?php

namespace App\Modules\Deduplication\Application\Data;

use App\Modules\Deduplication\Domain\CandidateDecision;
use App\Modules\Deduplication\Domain\CandidateUserDecision;
use App\Modules\Deduplication\Domain\ListingPair;
use DateTimeImmutable;

final readonly class DedupCandidate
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
        public ?CandidateUserDecision $userDecision,
        public ?string $decidedByUserId,
        public ?DateTimeImmutable $decidedAt,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}
}

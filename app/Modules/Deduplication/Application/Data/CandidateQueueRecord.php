<?php

namespace App\Modules\Deduplication\Application\Data;

use App\Modules\Deduplication\Domain\CandidateDecision;
use DateTimeImmutable;

final readonly class CandidateQueueRecord
{
    public function __construct(
        public string $id,
        public string $leftListingId,
        public string $rightListingId,
        public int $score,
        public CandidateDecision $proposedDecision,
        public string $ruleVersion,
        public bool $agencyCapped,
        public string $employerCompatibility,
        public DateTimeImmutable $createdAt,
    ) {}
}

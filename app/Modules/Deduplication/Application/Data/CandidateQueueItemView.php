<?php

namespace App\Modules\Deduplication\Application\Data;

use DateTimeImmutable;

final readonly class CandidateQueueItemView
{
    public function __construct(
        public string $id,
        public int $score,
        public string $ruleVersion,
        public bool $agencyCapped,
        public string $employerCompatibility,
        public DateTimeImmutable $createdAt,
        public CandidateSideView $left,
        public CandidateSideView $right,
    ) {}
}

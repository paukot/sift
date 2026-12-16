<?php

namespace App\Modules\Deduplication\Application\Data;

use App\Modules\Deduplication\Domain\DecisionType;
use DateTimeImmutable;

final readonly class ClusterMemberSummary
{
    /**
     * @param  array<string, mixed>  $evidence
     */
    public function __construct(
        public string $listingId,
        public DecisionType $decisionType,
        public string $ruleVersion,
        public ?int $similarityScore,
        public array $evidence,
        public DateTimeImmutable $addedAt,
    ) {}
}

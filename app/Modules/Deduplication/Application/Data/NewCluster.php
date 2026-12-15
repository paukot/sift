<?php

namespace App\Modules\Deduplication\Application\Data;

use App\Modules\Deduplication\Domain\ClusterStatus;
use App\Modules\Deduplication\Domain\DecisionType;
use DateTimeImmutable;

/**
 * A cluster around one listing, with the listing's first membership.
 */
final readonly class NewCluster
{
    /**
     * @param  array<string, mixed>  $evidence
     */
    public function __construct(
        public string $clusterId,
        public string $listingId,
        public ClusterStatus $status,
        public DateTimeImmutable $firstSeenAt,
        public DateTimeImmutable $lastActiveAt,
        public DecisionType $decisionType,
        public string $ruleVersion,
        public array $evidence,
        public DateTimeImmutable $at,
    ) {}
}

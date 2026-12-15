<?php

namespace App\Modules\Deduplication\Domain;

use DateTimeImmutable;

/**
 * A cluster member as the representative selection sees it. All ranks are
 * "higher is better" except `sourcePriority`, where a lower number is preferred.
 */
final readonly class RepresentativeCandidate
{
    public function __construct(
        public string $listingId,
        public int $lifecycleRank,
        public int $employerRank,
        public int $completeness,
        public DateTimeImmutable $changedAt,
        public int $sourcePriority,
    ) {}
}

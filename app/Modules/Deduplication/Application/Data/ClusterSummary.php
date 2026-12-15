<?php

namespace App\Modules\Deduplication\Application\Data;

use App\Modules\Deduplication\Domain\ClusterStatus;
use DateTimeImmutable;

final readonly class ClusterSummary
{
    public function __construct(
        public string $id,
        public string $representativeListingId,
        public ClusterStatus $status,
        public DateTimeImmutable $firstSeenAt,
        public DateTimeImmutable $lastActiveAt,
    ) {}
}

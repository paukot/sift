<?php

namespace App\Modules\Operations\Application\Data;

final readonly class SourceHealthOverview
{
    /**
     * @param  list<SourceHealthRow>  $rows
     */
    public function __construct(
        public array $rows,
        public HealthCounts $counts,
        public ?SourceListingCounts $listingCounts = null,
        public int $openQuarantineCount = 0,
        public bool $hidesBlocked = false,
    ) {}
}

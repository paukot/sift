<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingWorkMode;
use DateTimeImmutable;

final readonly class ListingSummary
{
    /**
     * @param  list<array<string, mixed>>  $locations
     * @param  list<SalaryRangeSummary>  $salaryRanges
     */
    public function __construct(
        public string $id,
        public string $sourceId,
        public string $externalId,
        public string $canonicalUrl,
        public LifecycleStatus $lifecycleStatus,
        public ?string $title,
        public ?string $employerName,
        public ?ListingWorkMode $workMode,
        public ?string $seniorityTermId,
        public ?string $seniorityCode,
        public ?string $seniorityName,
        public array $locations,
        public array $salaryRanges,
        public int $snapshotCount,
        public DateTimeImmutable $firstSeenAt,
        public DateTimeImmutable $lastSeenAt,
        public int $missingRunCount,
        public ?string $employerId = null,
        public ?DateTimeImmutable $publishedAt = null,
    ) {}
}

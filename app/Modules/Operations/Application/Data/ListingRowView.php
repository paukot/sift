<?php

namespace App\Modules\Operations\Application\Data;

use DateTimeImmutable;

final readonly class ListingRowView
{
    /**
     * @param  list<array<string, mixed>>  $locations
     * @param  list<SalaryView>  $salaryRanges
     */
    public function __construct(
        public string $id,
        public string $sourceCode,
        public string $sourceName,
        public bool $showSourceName,
        public bool $linkBackRequired,
        public string $externalId,
        public string $canonicalUrl,
        public string $lifecycleStatus,
        public ?string $title,
        public ?string $employerName,
        public ?string $workMode,
        public ?string $seniorityCode,
        public ?string $seniorityName,
        public array $locations,
        public array $salaryRanges,
        public int $snapshotCount,
        public DateTimeImmutable $firstSeenAt,
        public DateTimeImmutable $lastSeenAt,
        public int $missingRunCount,
        public ?string $employerId,
        public ?string $blockId,
        public ?DateTimeImmutable $publishedAt = null,
        public ?int $score = null,
        public bool $isApplied = false,
    ) {}
}

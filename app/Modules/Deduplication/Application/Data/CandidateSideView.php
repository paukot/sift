<?php

namespace App\Modules\Deduplication\Application\Data;

use DateTimeImmutable;

final readonly class CandidateSideView
{
    /**
     * @param  list<array<string, mixed>>  $locations
     * @param  list<array{formatted: string, contractLabel: ?string, isExplicit: bool}>  $salaries
     */
    public function __construct(
        public string $listingId,
        public ?string $clusterId,
        public string $title,
        public ?string $employerName,
        public ?bool $employerIsAgency,
        public string $sourceCode,
        public string $sourceName,
        public bool $showSourceName,
        public string $canonicalUrl,
        public string $lifecycleStatus,
        public bool $isLive,
        public ?string $workMode,
        public array $locations,
        public array $salaries,
        public ?DateTimeImmutable $publishedAt,
        public DateTimeImmutable $firstSeenAt,
        public string $workflowStatus,
        public int $noteCount,
        public int $tagCount,
        public ?string $followUpOn,
    ) {}
}

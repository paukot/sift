<?php

namespace App\Modules\Matching\Application\Data;

use DateTimeImmutable;

/**
 * One source listing of a cluster as the detail page shows it. Text fields are
 * plain text taken from the stored snapshot; nothing here is HTML.
 */
final readonly class ClusterMemberView
{
    /**
     * @param  list<array<string, mixed>>  $locations
     * @param  list<string>  $languages
     * @param  list<SalaryContextView>  $salaries
     * @param  list<SkillView>  $skills
     */
    public function __construct(
        public string $listingId,
        public bool $isRepresentative,
        public bool $isLive,
        public string $lifecycleStatus,
        public string $sourceCode,
        public string $sourceName,
        public bool $showSourceName,
        public string $canonicalUrl,
        public ?string $title,
        public ?string $employerName,
        public ?bool $employerIsAgency,
        public ?string $roleName,
        public ?string $seniorityName,
        public ?string $workMode,
        public ?string $officeFrequency,
        public array $locations,
        public array $languages,
        public ?DateTimeImmutable $publishedAt,
        public DateTimeImmutable $firstSeenAt,
        public DateTimeImmutable $lastSeenAt,
        public ?int $snapshotNumber,
        public int $snapshotCount,
        public ?string $description,
        public array $salaries,
        public array $skills,
        public string $decisionType = 'exact',
        public string $ruleVersion = 'exact-1',
        public ?int $similarityScore = null,
        public ?string $employerId = null,
        public ?string $matchKind = null,
    ) {}
}

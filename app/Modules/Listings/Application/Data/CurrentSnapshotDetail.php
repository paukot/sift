<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\ListingWorkMode;
use DateTimeImmutable;

final readonly class CurrentSnapshotDetail
{
    /**
     * @param  list<array<string, mixed>>  $locations
     * @param  list<string>  $languages
     * @param  list<array{code: string, field: ?string, detail: ?string}>  $warnings
     * @param  list<SalaryRangeSummary>  $salaryRanges
     * @param  array<string, list<SnapshotTermDetail>>  $termsByRelation
     * @param  list<ListingWorkMode>  $workModes  every work mode offered; workMode is the most remote
     * @param  list<string>  $seniorityNames  every seniority level, lowest first; seniorityName is the lowest
     */
    public function __construct(
        public string $id,
        public int $snapshotNumber,
        public DateTimeImmutable $observedAt,
        public DateTimeImmutable $validFrom,
        public ?DateTimeImmutable $validTo,
        public string $title,
        public string $normalizedTitle,
        public ?string $description,
        public ?string $roleTermId,
        public ?string $roleName,
        public ?string $seniorityTermId,
        public ?string $seniorityName,
        public ?ListingWorkMode $workMode,
        public ?string $officeFrequency,
        public array $locations,
        public array $languages,
        public array $warnings,
        public string $adapterVersion,
        public string $parserVersion,
        public string $normalizerVersion,
        public string $dictionaryVersion,
        public string $hashVersion,
        public int $policyVersion,
        public string $contentHash,
        public string $shortContentHash,
        public array $salaryRanges,
        public array $termsByRelation,
        public array $workModes = [],
        public array $seniorityNames = [],
    ) {}
}

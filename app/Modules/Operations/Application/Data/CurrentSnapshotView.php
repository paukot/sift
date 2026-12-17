<?php

namespace App\Modules\Operations\Application\Data;

use DateTimeImmutable;

final readonly class CurrentSnapshotView
{
    /**
     * @param  list<array<string, mixed>>  $locations
     * @param  list<string>  $languages
     * @param  list<array{code: string, field: ?string, detail: ?string}>  $warnings
     * @param  list<SalaryView>  $salaryRanges
     * @param  array<string, list<SnapshotTermView>>  $termsByRelation
     * @param  list<string>  $seniorityNames  every seniority level, lowest first
     * @param  list<string>  $workModes  every work mode offered, most remote first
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
        public ?string $roleName,
        public ?string $seniorityName,
        public ?string $workMode,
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
        public array $seniorityNames = [],
        public array $workModes = [],
    ) {}
}

<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\ListingWorkMode;
use DateTimeImmutable;

/**
 * Everything needed to write one listing snapshot with its salary ranges and
 * term links in a single repository call.
 */
final readonly class NewSnapshot
{
    /**
     * @param  list<array<string, mixed>>  $locations
     * @param  list<string>  $languages
     * @param  array<string, mixed>  $sourceAttributes
     * @param  array<string, int>  $fieldConfidence
     * @param  list<array{code: string, field: ?string, detail: ?string}>  $warnings
     * @param  array<string, mixed>  $canonicalContent
     * @param  list<NewSalaryRange>  $salaries
     * @param  list<NewSnapshotTerm>  $terms
     * @param  list<ListingWorkMode>  $workModes
     */
    public function __construct(
        public string $listingId,
        public int $snapshotNumber,
        public DateTimeImmutable $observedAt,
        public DateTimeImmutable $validFrom,
        public ContentVersions $versions,
        public string $hashVersion,
        public string $contentHash,
        public string $title,
        public string $normalizedTitle,
        public ?string $description,
        public ?string $descriptionHash,
        public ?string $employerId,
        public ?string $roleTermId,
        public ?string $seniorityTermId,
        public ?ListingWorkMode $workMode,
        public ?DateTimeImmutable $publishedAt,
        public ?DateTimeImmutable $expiresAt,
        public array $locations,
        public array $languages,
        public array $sourceAttributes,
        public array $fieldConfidence,
        public array $warnings,
        public array $canonicalContent,
        public array $salaries,
        public array $terms,
        public ?string $rawRecordId = null,
        public array $workModes = [],
        public ?int $officeDaysPerWeek = null,
    ) {}
}

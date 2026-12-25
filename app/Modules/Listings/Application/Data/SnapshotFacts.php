<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingWorkMode;
use DateTimeImmutable;

/**
 * What a consumer such as matching reads about one snapshot of a listing: the
 * stored values and the taxonomy term IDS, never codes. Listings does not
 * import Taxonomy, so the consumer resolves the ids itself. `isCurrent` says
 * whether the snapshot is still the one its listing points at. `lifecycleStatus`
 * and `lastSeenAt` belong to the listing, as does `removedAt`, the last time its
 * board took it down (it may be listed again since), `lastMaterialChangeAt` is the latest
 * detected material field change (null when none was ever detected).
 * `workModes` is every work mode the listing offers (`workMode` is the most
 * remote of them) and `officeDaysPerWeek` the office days a week the board
 * states (null when unknown); every seniority level is a seniority term in `terms`.
 */
final readonly class SnapshotFacts
{
    /**
     * @param  list<array<string, mixed>>  $locations  stored location entries (kind, raw, city, country, remote)
     * @param  list<string>  $languages
     * @param  list<SnapshotSalaryFact>  $salaries
     * @param  list<SnapshotTermFact>  $terms  every term link of the snapshot, any relation
     * @param  list<ListingWorkMode>  $workModes
     */
    public function __construct(
        public string $snapshotId,
        public string $listingId,
        public string $sourceId,
        public string $sourceCode,
        public bool $isCurrent,
        public LifecycleStatus $lifecycleStatus,
        public string $contentHash,
        public string $hashVersion,
        public string $dictionaryVersion,
        public string $title,
        public ?string $roleTermId,
        public ?string $seniorityTermId,
        public ?ListingWorkMode $workMode,
        public ?string $officeFrequency,
        public array $locations,
        public array $languages,
        public ?string $employerName,
        public ?bool $employerIsAgency,
        public ?DateTimeImmutable $publishedAt,
        public DateTimeImmutable $firstSeenAt,
        public DateTimeImmutable $lastSeenAt,
        public ?DateTimeImmutable $lastMaterialChangeAt,
        public array $salaries,
        public array $terms,
        public ?string $normalizedTitle = null,
        public ?string $descriptionHash = null,
        public ?string $employerId = null,
        public ?string $employerNormalizedName = null,
        public ?string $employerDomain = null,
        public array $workModes = [],
        public ?int $officeDaysPerWeek = null,
        public ?string $employerMatchName = null,
        public ?DateTimeImmutable $expiresAt = null,
        public ?DateTimeImmutable $removedAt = null,
    ) {}
}

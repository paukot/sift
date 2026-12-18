<?php

namespace App\Modules\Operations\Application\Data;

use App\Modules\Workflow\Application\Data\VacancyCandidate;
use DateTimeImmutable;

final readonly class ListingDetailView
{
    /**
     * @param  list<SnapshotHistoryView>  $snapshots
     * @param  list<ObservationView>  $observations
     * @param  list<StatusEventView>  $statusEvents
     */
    public function __construct(
        public string $id,
        public ListingSourceAttribution $source,
        public string $externalId,
        public string $canonicalUrl,
        public string $lifecycleStatus,
        public int $missingRunCount,
        public DateTimeImmutable $firstSeenAt,
        public DateTimeImmutable $lastSeenAt,
        public ?DateTimeImmutable $lastCheckedAt,
        public ?DateTimeImmutable $lastDetailFetchedAt,
        public ?DateTimeImmutable $publishedAt,
        public ?DateTimeImmutable $expiresAt,
        public ?DateTimeImmutable $removedAt,
        public ?DateTimeImmutable $reactivatedAt,
        public ?EmployerView $employer,
        public ?CurrentSnapshotView $currentSnapshot,
        public array $snapshots,
        public array $observations,
        public array $statusEvents,
        public ?int $score = null,
        public bool $isApplied = false,
        public ?VacancyCandidate $application = null,
    ) {}
}

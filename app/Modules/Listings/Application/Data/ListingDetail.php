<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\LifecycleStatus;
use DateTimeImmutable;

final readonly class ListingDetail
{
    /**
     * @param  list<SnapshotHistoryItem>  $snapshots
     * @param  list<ObservationDetail>  $observations
     * @param  list<StatusEventDetail>  $statusEvents
     */
    public function __construct(
        public string $id,
        public string $sourceId,
        public string $externalId,
        public string $canonicalUrl,
        public LifecycleStatus $lifecycleStatus,
        public int $missingRunCount,
        public DateTimeImmutable $firstSeenAt,
        public DateTimeImmutable $lastSeenAt,
        public ?DateTimeImmutable $lastCheckedAt,
        public ?DateTimeImmutable $lastDetailFetchedAt,
        public ?DateTimeImmutable $publishedAt,
        public ?DateTimeImmutable $expiresAt,
        public ?DateTimeImmutable $removedAt,
        public ?DateTimeImmutable $reactivatedAt,
        public ?EmployerSummary $employer,
        public ?CurrentSnapshotDetail $currentSnapshot,
        public array $snapshots,
        public array $observations,
        public array $statusEvents,
    ) {}
}

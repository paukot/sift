<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\LifecycleStatus;
use DateTimeImmutable;

/**
 * What Ingestion needs to know about a listing it already tracks to decide
 * whether a detail fetch is due: when the detail page was last read, for which
 * list-page data and adapter version (`listFingerprint`).
 */
final readonly class TrackedListing
{
    public function __construct(
        public string $listingId,
        public string $sourceId,
        public string $externalId,
        public LifecycleStatus $status,
        public int $missingRunCount,
        public ?string $currentSnapshotId,
        public ?DateTimeImmutable $lastSeenAt,
        public ?DateTimeImmutable $lastDetailFetchedAt,
        public ?string $listFingerprint = null,
    ) {}
}

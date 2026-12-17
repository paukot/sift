<?php

namespace App\Modules\Listings\Application\Contracts;

use App\Modules\Listings\Application\Data\LockedListing;
use App\Modules\Listings\Application\Data\TrackedListing;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingIdentityConflict;
use DateTimeImmutable;

interface ListingRepository
{
    /**
     * Returns the listing of (source, external id) locked for the rest of the
     * transaction, creating it first when it does not exist. Two concurrent
     * calls cannot create two rows: the creation is insert-on-conflict.
     *
     * @throws ListingIdentityConflict when the canonical url belongs to another listing of the source
     */
    public function lockOrCreate(string $sourceId, string $externalId, string $canonicalUrl, DateTimeImmutable $seenAt): LockedListing;

    public function lockExisting(string $sourceId, string $externalId): ?TrackedListing;

    /**
     * Records a sighting: moves last_seen_at forward (never back) and resets
     * the missing-run counter to zero.
     */
    public function markSeen(string $listingId, DateTimeImmutable $seenAt): void;

    /**
     * Resets the missing-run counter to zero without touching any timestamp.
     */
    public function resetMissing(string $listingId): void;

    /**
     * Records a successful content check (last_checked_at) and, for a detail
     * fetch, last_detail_fetched_at and the list fingerprint it was made for.
     */
    public function markChecked(string $listingId, DateTimeImmutable $checkedAt, bool $detailFetched, ?string $listFingerprint = null): void;

    public function attachSnapshot(
        string $listingId,
        string $snapshotId,
        ?string $employerId,
        ?DateTimeImmutable $publishedAt,
        ?DateTimeImmutable $expiresAt,
    ): void;

    /**
     * Moves the listing to a new lifecycle status and appends the status event.
     * Sets removed_at when it becomes removed and reactivated_at when it
     * becomes active again. A creation event passes `$from = null`.
     */
    public function changeStatus(
        string $listingId,
        ?LifecycleStatus $from,
        LifecycleStatus $to,
        string $reasonCode,
        ?string $runId,
        DateTimeImmutable $occurredAt,
    ): void;

    /**
     * The tracked listings among the given external ids of a source, keyed by
     * external id.
     *
     * @param  list<string>  $externalIds
     * @return array<string, TrackedListing>
     */
    public function findTracked(string $sourceId, array $externalIds): array;

    /**
     * Active and stale listings of a source, in a stable order, read lazily so
     * a large source does not load into memory at once. Removed listings are
     * not included.
     *
     * @return iterable<TrackedListing>
     */
    public function liveListings(string $sourceId): iterable;

    /**
     * Adds one to the missing-run counter and returns the new value.
     */
    public function incrementMissing(string $listingId): int;
}

<?php

namespace App\Modules\Listings\Infrastructure\Persistence;

use App\Modules\Listings\Application\Contracts\ListingRepository;
use App\Modules\Listings\Application\Data\LockedListing;
use App\Modules\Listings\Application\Data\TrackedListing;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingIdentityConflict;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Listings\Infrastructure\Models\SourceStatusEvent;
use App\Shared\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class EloquentListingRepository implements ListingRepository
{
    private const CHUNK_SIZE = 500;

    public function __construct(private Clock $clock) {}

    public function lockOrCreate(string $sourceId, string $externalId, string $canonicalUrl, DateTimeImmutable $seenAt): LockedListing
    {
        $now = $this->clock->now();

        $created = SourceListing::query()->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'source_id' => $sourceId,
            'external_id' => $externalId,
            'canonical_url' => $canonicalUrl,
            'lifecycle_status' => LifecycleStatus::Active->value,
            'first_seen_at' => $seenAt,
            'last_seen_at' => $seenAt,
            'missing_run_count' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]) === 1;

        $record = $this->lockedRecord($sourceId, $externalId);

        if ($record === null) {
            throw ListingIdentityConflict::canonicalUrlTaken($sourceId, $externalId, $canonicalUrl);
        }

        return new LockedListing($this->toTracked($record), $created);
    }

    public function lockExisting(string $sourceId, string $externalId): ?TrackedListing
    {
        $record = $this->lockedRecord($sourceId, $externalId);

        return $record === null ? null : $this->toTracked($record);
    }

    public function markSeen(string $listingId, DateTimeImmutable $seenAt): void
    {
        $now = $this->clock->now();

        SourceListing::query()->whereKey($listingId)->where('last_seen_at', '<', $seenAt)->update([
            'last_seen_at' => $seenAt,
            'updated_at' => $now,
        ]);

        $this->resetMissing($listingId);
    }

    public function resetMissing(string $listingId): void
    {
        SourceListing::query()->whereKey($listingId)->where('missing_run_count', '>', 0)->update([
            'missing_run_count' => 0,
            'updated_at' => $this->clock->now(),
        ]);
    }

    public function markChecked(string $listingId, DateTimeImmutable $checkedAt, bool $detailFetched, ?string $listFingerprint = null): void
    {
        $now = $this->clock->now();

        SourceListing::query()
            ->whereKey($listingId)
            ->where(fn ($query) => $query->whereNull('last_checked_at')->orWhere('last_checked_at', '<', $checkedAt))
            ->update(['last_checked_at' => $checkedAt, 'updated_at' => $now]);

        if ($detailFetched) {
            SourceListing::query()
                ->whereKey($listingId)
                ->where(fn ($query) => $query->whereNull('last_detail_fetched_at')->orWhere('last_detail_fetched_at', '<', $checkedAt))
                ->update(array_filter(
                    ['last_detail_fetched_at' => $checkedAt, 'list_fingerprint' => $listFingerprint, 'updated_at' => $now],
                    static fn (mixed $value): bool => $value !== null,
                ));
        }
    }

    public function attachSnapshot(
        string $listingId,
        string $snapshotId,
        ?string $employerId,
        ?DateTimeImmutable $publishedAt,
        ?DateTimeImmutable $expiresAt,
    ): void {
        SourceListing::query()->whereKey($listingId)->update([
            'current_snapshot_id' => $snapshotId,
            'employer_id' => $employerId,
            'published_at' => $publishedAt,
            'expires_at' => $expiresAt,
            'updated_at' => $this->clock->now(),
        ]);
    }

    public function changeStatus(
        string $listingId,
        ?LifecycleStatus $from,
        LifecycleStatus $to,
        string $reasonCode,
        ?string $runId,
        DateTimeImmutable $occurredAt,
    ): void {
        $changes = ['lifecycle_status' => $to->value, 'updated_at' => $this->clock->now()];

        if ($to === LifecycleStatus::Removed) {
            $changes['removed_at'] = $occurredAt;
        }

        if ($to === LifecycleStatus::Active && $from !== null && $from !== LifecycleStatus::Active) {
            $changes['reactivated_at'] = $occurredAt;
        }

        SourceListing::query()->whereKey($listingId)->update($changes);

        $now = $this->clock->now();

        SourceStatusEvent::query()->insert([
            'id' => (string) Str::uuid7(),
            'source_listing_id' => $listingId,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'reason_code' => $reasonCode,
            'ingestion_run_id' => $runId,
            'occurred_at' => $occurredAt,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function findTracked(string $sourceId, array $externalIds): array
    {
        $tracked = [];

        foreach (array_chunk(array_values(array_unique($externalIds)), 1000) as $chunk) {
            $records = SourceListing::query()
                ->where('source_id', $sourceId)
                ->whereIn('external_id', $chunk)
                ->get();

            foreach ($records as $record) {
                $tracked[$record->external_id] = $this->toTracked($record);
            }
        }

        return $tracked;
    }

    public function liveListings(string $sourceId): iterable
    {
        return SourceListing::query()
            ->where('source_id', $sourceId)
            ->whereIn('lifecycle_status', [LifecycleStatus::Active->value, LifecycleStatus::Stale->value])
            ->lazyById(self::CHUNK_SIZE)
            ->map(fn (SourceListing $record): TrackedListing => $this->toTracked($record));
    }

    public function incrementMissing(string $listingId): int
    {
        SourceListing::query()->whereKey($listingId)->update([
            'missing_run_count' => DB::raw('missing_run_count + 1'),
            'updated_at' => $this->clock->now(),
        ]);

        return (int) SourceListing::query()->whereKey($listingId)->value('missing_run_count');
    }

    private function lockedRecord(string $sourceId, string $externalId): ?SourceListing
    {
        return SourceListing::query()
            ->where('source_id', $sourceId)
            ->where('external_id', $externalId)
            ->lockForUpdate()
            ->first();
    }

    private function toTracked(SourceListing $record): TrackedListing
    {
        return new TrackedListing(
            listingId: $record->id,
            sourceId: $record->source_id,
            externalId: $record->external_id,
            status: $record->lifecycle_status,
            missingRunCount: $record->missing_run_count,
            currentSnapshotId: $record->current_snapshot_id,
            lastSeenAt: $record->last_seen_at->toDateTimeImmutable(),
            lastDetailFetchedAt: $record->last_detail_fetched_at?->toDateTimeImmutable(),
            listFingerprint: $record->list_fingerprint,
        );
    }
}

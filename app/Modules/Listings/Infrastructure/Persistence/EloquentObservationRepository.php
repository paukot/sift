<?php

namespace App\Modules\Listings\Infrastructure\Persistence;

use App\Modules\Listings\Application\Contracts\ObservationRepository;
use App\Modules\Listings\Application\Data\NewObservation;
use App\Modules\Listings\Application\Data\StoredObservation;
use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Listings\Infrastructure\Models\ListingObservation;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Shared\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Support\Str;

final readonly class EloquentObservationRepository implements ObservationRepository
{
    public function __construct(private Clock $clock) {}

    public function find(string $listingId, string $runId, ObservationKind $kind): ?StoredObservation
    {
        $record = ListingObservation::query()
            ->where('source_listing_id', $listingId)
            ->where('ingestion_run_id', $runId)
            ->where('kind', $kind->value)
            ->first();

        return $record === null ? null : new StoredObservation($record->id, $record->result, $record->snapshot_id);
    }

    public function insertIfAbsent(NewObservation $observation): ?string
    {
        $id = (string) Str::uuid7();
        $now = $this->clock->now();

        $inserted = ListingObservation::query()->insertOrIgnore([
            'id' => $id,
            'source_listing_id' => $observation->listingId,
            'ingestion_run_id' => $observation->runId,
            'kind' => $observation->kind->value,
            'observed_at' => $observation->observedAt,
            'result' => $observation->result->value,
            'content_hash' => $observation->contentHash,
            'snapshot_id' => $observation->snapshotId,
            'http_status' => $observation->httpStatus,
            'availability_signal' => $observation->availabilitySignal,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $inserted === 1 ? $id : null;
    }

    public function deleteBefore(string $sourceId, DateTimeImmutable $cutoff): int
    {
        return ListingObservation::query()
            ->whereIn('source_listing_id', SourceListing::query()->select('id')->where('source_id', $sourceId))
            ->where('observed_at', '<', $cutoff)
            ->delete();
    }
}

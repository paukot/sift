<?php

namespace App\Modules\Ingestion\Infrastructure\Persistence;

use App\Modules\Ingestion\Application\Contracts\SeenListingRegistry;
use App\Modules\Ingestion\Infrastructure\Models\SeenListingRecord;

final class EloquentSeenListingRegistry implements SeenListingRegistry
{
    private const INSERT_CHUNK = 1000;

    public function remember(string $runId, array $externalIds): void
    {
        foreach (array_chunk(array_values(array_unique($externalIds)), self::INSERT_CHUNK) as $chunk) {
            SeenListingRecord::query()->insertOrIgnore(array_map(
                static fn (string $externalId): array => ['ingestion_run_id' => $runId, 'external_id' => $externalId],
                $chunk,
            ));
        }
    }

    public function externalIds(string $runId): iterable
    {
        foreach (SeenListingRecord::query()->where('ingestion_run_id', $runId)->lazyById(2000, 'external_id') as $record) {
            yield $record->external_id;
        }
    }

    public function count(string $runId): int
    {
        return SeenListingRecord::query()->where('ingestion_run_id', $runId)->count();
    }

    public function clear(string $runId): void
    {
        SeenListingRecord::query()->where('ingestion_run_id', $runId)->delete();
    }
}

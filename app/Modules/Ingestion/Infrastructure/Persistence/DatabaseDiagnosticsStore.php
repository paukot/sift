<?php

namespace App\Modules\Ingestion\Infrastructure\Persistence;

use App\Modules\Ingestion\Application\Contracts\DiagnosticsStore;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final readonly class DatabaseDiagnosticsStore implements DiagnosticsStore
{
    public function deleteBefore(DateTimeImmutable $cutoff): array
    {
        return [
            'errors_deleted' => DB::table('ingestion_errors')->where('occurred_at', '<', $cutoff)->delete(),
            'quarantine_deleted' => DB::table('quarantined_records')->where('status', '<>', 'open')->where('last_seen_at', '<', $cutoff)->delete(),
            'seen_deleted' => DB::table('ingestion_run_seen_listings')
                ->whereIn('ingestion_run_id', DB::table('ingestion_runs')->select('id')->where('finished_at', '<', $cutoff))
                ->delete(),
        ];
    }

    public function deleteQuarantineForSource(string $sourceId): int
    {
        return DB::table('quarantined_records')->where('source_id', $sourceId)->delete();
    }
}

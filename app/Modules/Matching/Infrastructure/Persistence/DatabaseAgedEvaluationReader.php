<?php

namespace App\Modules\Matching\Infrastructure\Persistence;

use App\Modules\Matching\Application\Contracts\AgedEvaluationReader;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final class DatabaseAgedEvaluationReader implements AgedEvaluationReader
{
    public function snapshotsAgedPast(string $presetVersionId, array $limitDays, DateTimeImmutable $now): array
    {
        $limits = implode(',', array_fill(0, count($limitDays), '(?::int)'));

        // An age of N whole days is still accepted, so a limit is passed at N + 1 days.
        $rows = DB::select(<<<SQL
            SELECT e.snapshot_id
            FROM (
                SELECT DISTINCT ON (snapshot_id) snapshot_id, evaluated_at, eligible
                FROM match_evaluations
                WHERE preset_version_id = ?
                ORDER BY snapshot_id, evaluated_at DESC, id ASC
            ) e
            JOIN source_listings l ON l.current_snapshot_id = e.snapshot_id AND l.lifecycle_status <> 'removed'
            JOIN listing_snapshots s ON s.id = e.snapshot_id
            WHERE e.eligible AND EXISTS (
                SELECT 1
                FROM (VALUES {$limits}) AS age(days)
                CROSS JOIN LATERAL (
                    SELECT COALESCE(s.published_at, l.published_at, l.first_seen_at) + (age.days + 1) * interval '24 hours' AS passed_at
                ) crossing
                WHERE crossing.passed_at > e.evaluated_at AND crossing.passed_at <= ?
            )
            ORDER BY e.snapshot_id
            SQL, [$presetVersionId, ...$limitDays, $now->format('Y-m-d H:i:sP')]);

        return array_values(array_map(static fn (object $row): string => (string) ((array) $row)['snapshot_id'], $rows));
    }
}

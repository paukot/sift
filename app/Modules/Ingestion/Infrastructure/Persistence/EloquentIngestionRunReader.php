<?php

namespace App\Modules\Ingestion\Infrastructure\Persistence;

use App\Modules\Ingestion\Application\Contracts\IngestionRunReader;
use App\Modules\Ingestion\Application\Data\RecordedError;
use App\Modules\Ingestion\Application\Data\RunPage;
use App\Modules\Ingestion\Application\Data\SourceRunActivity;
use App\Modules\Ingestion\Application\Data\SourceRunMetrics;
use App\Modules\Ingestion\Application\Data\SourceRunOverview;
use App\Modules\Ingestion\Domain\IngestionRun;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Infrastructure\Models\IngestionErrorRecord;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class EloquentIngestionRunReader implements IngestionRunReader
{
    public function __construct(private IngestionRunMapper $mapper) {}

    public function activityBySource(array $sourceIds): array
    {
        if ($sourceIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($sourceIds), '?'));
        $finalPlaceholders = implode(', ', array_fill(0, count($this->finalStatusValues()), '?'));
        $finalStatuses = $this->finalStatusValues();

        $rows = DB::select(
            "WITH scoped AS (
                SELECT
                    *,
                    ROW_NUMBER() OVER (PARTITION BY source_id ORDER BY created_at DESC, id DESC) AS rn_attempted,
                    CASE
                        WHEN status IN ({$finalPlaceholders}) THEN ROW_NUMBER() OVER (
                            PARTITION BY source_id, (CASE WHEN status IN ({$finalPlaceholders}) THEN 1 ELSE 0 END)
                            ORDER BY created_at DESC, id DESC
                        )
                    END AS rn_finished,
                    MAX(CASE WHEN status = ? THEN finished_at END) OVER (PARTITION BY source_id) AS _last_succeeded_at
                FROM ingestion_runs
                WHERE source_id IN ({$placeholders})
            )
            SELECT *, 'attempted' AS _pick FROM scoped WHERE rn_attempted = 1
            UNION ALL
            SELECT *, 'finished' AS _pick FROM scoped WHERE rn_finished = 1",
            [...$finalStatuses, ...$finalStatuses, IngestionRunStatus::Succeeded->value, ...$sourceIds],
        );

        /** @var array<string, IngestionRun> $lastAttempted */
        $lastAttempted = [];
        /** @var array<string, IngestionRun> $lastFinished */
        $lastFinished = [];
        /** @var array<string, \DateTimeImmutable> $lastSucceeded */
        $lastSucceeded = [];

        foreach (IngestionRunRecord::hydrate($rows) as $record) {
            $sourceId = $record->source_id;
            $pick = $record->getAttribute('_pick');

            if ($pick === 'attempted') {
                $lastAttempted[$sourceId] = $this->mapper->toDomain($record);
                $succeededAt = $record->getAttribute('_last_succeeded_at');

                if ($succeededAt !== null) {
                    $lastSucceeded[$sourceId] = CarbonImmutable::parse((string) $succeededAt)->toDateTimeImmutable();
                }
            } elseif ($pick === 'finished') {
                $lastFinished[$sourceId] = $this->mapper->toDomain($record);
            }
        }

        $activity = [];

        foreach ($sourceIds as $sourceId) {
            $activity[$sourceId] = new SourceRunActivity(
                lastAttempted: $lastAttempted[$sourceId] ?? null,
                lastFinished: $lastFinished[$sourceId] ?? null,
                lastSucceededAt: $lastSucceeded[$sourceId] ?? null,
            );
        }

        return $activity;
    }

    public function runsOfSource(string $sourceId, int $limit, ?string $cursor): RunPage
    {
        $page = IngestionRunRecord::query()
            ->where('source_id', $sourceId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate(perPage: $limit, cursor: $cursor);

        return new RunPage(
            runs: array_values(array_map(
                fn (IngestionRunRecord $record): IngestionRun => $this->mapper->toDomain($record),
                $page->items(),
            )),
            nextCursor: $page->nextCursor()?->encode(),
            previousCursor: $page->previousCursor()?->encode(),
        );
    }

    public function recentErrorsOfSource(string $sourceId, int $limit): array
    {
        return array_values(IngestionErrorRecord::query()
            ->whereIn('ingestion_run_id', IngestionRunRecord::query()->select('id')->where('source_id', $sourceId))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(static fn (IngestionErrorRecord $error): RecordedError => new RecordedError(
                runId: $error->ingestion_run_id,
                failureCategory: $error->failure_category,
                code: $error->code,
                message: $error->message,
                retryable: $error->retryable,
                listingReference: $error->listing_reference,
                occurredAt: $error->occurred_at->toDateTimeImmutable(),
            ))
            ->all());
    }

    public function metricsBySource(array $sourceIds): array
    {
        if ($sourceIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($sourceIds), '?'));
        $rows = DB::select(
            "WITH base AS (
                SELECT
                    source_id,
                    status,
                    finished_at,
                    created_at,
                    id,
                    COALESCE((metrics->>'parse_failures')::int, 0) AS parse_failures,
                    COALESCE((metrics->>'discovery_complete')::boolean, false) AS discovery_complete
                FROM ingestion_runs
                WHERE source_id IN ({$placeholders})
                  AND status IN ('succeeded', 'partial', 'failed', 'blocked')
            ),
            ranked AS (
                SELECT
                    source_id,
                    status,
                    parse_failures,
                    ROW_NUMBER() OVER (PARTITION BY source_id ORDER BY finished_at DESC NULLS LAST, created_at DESC, id DESC) AS rn
                FROM base
            ),
            recent_agg AS (
                SELECT
                    source_id,
                    COUNT(*) AS total_runs,
                    SUM(CASE WHEN status = 'succeeded' THEN 1 ELSE 0 END) AS succeeded_runs,
                    SUM(parse_failures) AS parse_failures
                FROM ranked
                WHERE rn <= 10
                GROUP BY source_id
            ),
            complete_agg AS (
                SELECT
                    source_id,
                    MAX(finished_at) AS last_complete_at
                FROM base
                WHERE status = 'succeeded' AND finished_at IS NOT NULL AND discovery_complete = true
                GROUP BY source_id
            )
            SELECT
                COALESCE(r.source_id, c.source_id) AS source_id,
                COALESCE(r.total_runs, 0) AS total_runs,
                COALESCE(r.succeeded_runs, 0) AS succeeded_runs,
                COALESCE(r.parse_failures, 0) AS parse_failures,
                c.last_complete_at
            FROM recent_agg r
            FULL OUTER JOIN complete_agg c ON c.source_id = r.source_id",
            $sourceIds,
        );

        $metrics = [];

        foreach ($sourceIds as $sourceId) {
            $metrics[$sourceId] = SourceRunMetrics::empty();
        }

        foreach ($rows as $row) {
            $sourceId = (string) $row->source_id;
            $metrics[$sourceId] = new SourceRunMetrics(
                recentRunsTotal: (int) $row->total_runs,
                recentRunsSucceeded: (int) $row->succeeded_runs,
                recentParseFailures: (int) $row->parse_failures,
                lastCompleteRunAt: $row->last_complete_at === null ? null : CarbonImmutable::parse((string) $row->last_complete_at)->toDateTimeImmutable(),
            );
        }

        return $metrics;
    }

    public function overviewBySource(array $sourceIds): array
    {
        if ($sourceIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($sourceIds), '?'));
        $finalStatuses = $this->finalStatusValues();
        $finalPlaceholders = implode(', ', array_fill(0, count($finalStatuses), '?'));

        $rows = DB::select(
            "WITH scoped AS (
                SELECT
                    *,
                    ROW_NUMBER() OVER (PARTITION BY source_id ORDER BY created_at DESC, id DESC) AS rn_attempted,
                    CASE
                        WHEN status IN ({$finalPlaceholders}) THEN ROW_NUMBER() OVER (
                            PARTITION BY source_id, (CASE WHEN status IN ({$finalPlaceholders}) THEN 1 ELSE 0 END)
                            ORDER BY created_at DESC, id DESC
                        )
                    END AS rn_finished,
                    MAX(CASE WHEN status = ? THEN finished_at END) OVER (PARTITION BY source_id) AS _last_succeeded_at,
                    COALESCE((metrics->>'parse_failures')::int, 0) AS _parse_failures,
                    COALESCE((metrics->>'discovery_complete')::boolean, false) AS _discovery_complete
                FROM ingestion_runs
                WHERE source_id IN ({$placeholders})
            ),
            finished_ranked AS (
                SELECT
                    source_id,
                    status,
                    _parse_failures,
                    ROW_NUMBER() OVER (PARTITION BY source_id ORDER BY finished_at DESC NULLS LAST, created_at DESC, id DESC) AS rn_metrics
                FROM scoped
                WHERE status IN ('succeeded', 'partial', 'failed', 'blocked')
            ),
            recent_agg AS (
                SELECT
                    source_id,
                    COUNT(*) AS _total_runs,
                    SUM(CASE WHEN status = 'succeeded' THEN 1 ELSE 0 END) AS _succeeded_runs,
                    SUM(_parse_failures) AS _sum_parse_failures
                FROM finished_ranked
                WHERE rn_metrics <= 10
                GROUP BY source_id
            ),
            complete_agg AS (
                SELECT
                    source_id,
                    MAX(finished_at) AS _last_complete_at
                FROM scoped
                WHERE status = 'succeeded' AND finished_at IS NOT NULL AND _discovery_complete = true
                GROUP BY source_id
            )
            SELECT
                s.*,
                COALESCE(r._total_runs, 0) AS _total_runs,
                COALESCE(r._succeeded_runs, 0) AS _succeeded_runs,
                COALESCE(r._sum_parse_failures, 0) AS _sum_parse_failures,
                c._last_complete_at,
                'attempted' AS _pick
            FROM scoped s
            LEFT JOIN recent_agg r ON r.source_id = s.source_id
            LEFT JOIN complete_agg c ON c.source_id = s.source_id
            WHERE s.rn_attempted = 1
            UNION ALL
            SELECT
                s.*,
                0 AS _total_runs,
                0 AS _succeeded_runs,
                0 AS _sum_parse_failures,
                NULL::timestamptz AS _last_complete_at,
                'finished' AS _pick
            FROM scoped s
            WHERE s.rn_finished = 1",
            [...$finalStatuses, ...$finalStatuses, IngestionRunStatus::Succeeded->value, ...$sourceIds],
        );

        /** @var array<string, IngestionRun> $lastAttempted */
        $lastAttempted = [];
        /** @var array<string, IngestionRun> $lastFinished */
        $lastFinished = [];
        /** @var array<string, \DateTimeImmutable> $lastSucceeded */
        $lastSucceeded = [];
        /** @var array<string, SourceRunMetrics> $metrics */
        $metrics = [];

        foreach (IngestionRunRecord::hydrate($rows) as $record) {
            $sourceId = $record->source_id;
            $pick = $record->getAttribute('_pick');

            if ($pick === 'attempted') {
                $lastAttempted[$sourceId] = $this->mapper->toDomain($record);
                $succeededAt = $record->getAttribute('_last_succeeded_at');

                if ($succeededAt !== null) {
                    $lastSucceeded[$sourceId] = CarbonImmutable::parse((string) $succeededAt)->toDateTimeImmutable();
                }

                $completeAt = $record->getAttribute('_last_complete_at');

                $metrics[$sourceId] = new SourceRunMetrics(
                    recentRunsTotal: (int) ($record->getAttribute('_total_runs') ?? 0),
                    recentRunsSucceeded: (int) ($record->getAttribute('_succeeded_runs') ?? 0),
                    recentParseFailures: (int) ($record->getAttribute('_sum_parse_failures') ?? 0),
                    lastCompleteRunAt: $completeAt === null ? null : CarbonImmutable::parse((string) $completeAt)->toDateTimeImmutable(),
                );
            } elseif ($pick === 'finished') {
                $lastFinished[$sourceId] = $this->mapper->toDomain($record);
            }
        }

        $overview = [];

        foreach ($sourceIds as $sourceId) {
            $overview[$sourceId] = new SourceRunOverview(
                activity: new SourceRunActivity(
                    lastAttempted: $lastAttempted[$sourceId] ?? null,
                    lastFinished: $lastFinished[$sourceId] ?? null,
                    lastSucceededAt: $lastSucceeded[$sourceId] ?? null,
                ),
                metrics: $metrics[$sourceId] ?? SourceRunMetrics::empty(),
            );
        }

        return $overview;
    }

    /**
     * @return list<string>
     */
    private function finalStatusValues(): array
    {
        return array_values(array_map(
            static fn (IngestionRunStatus $status): string => $status->value,
            array_filter(IngestionRunStatus::cases(), static fn (IngestionRunStatus $status): bool => $status->isTerminal()),
        ));
    }
}

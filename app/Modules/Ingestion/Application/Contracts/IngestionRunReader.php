<?php

namespace App\Modules\Ingestion\Application\Contracts;

use App\Modules\Ingestion\Application\Data\RecordedError;
use App\Modules\Ingestion\Application\Data\RunPage;
use App\Modules\Ingestion\Application\Data\SourceRunActivity;
use App\Modules\Ingestion\Application\Data\SourceRunMetrics;
use App\Modules\Ingestion\Application\Data\SourceRunOverview;

/**
 * Read-only queries over ingestion runs for other modules. Every method is
 * bounded: it costs a constant number of queries whatever the history holds.
 */
interface IngestionRunReader
{
    /**
     * Recent activity of each given source, keyed by source ID. A source
     * without runs maps to SourceRunActivity::none().
     *
     * @param  list<string>  $sourceIds
     * @return array<string, SourceRunActivity>
     */
    public function activityBySource(array $sourceIds): array;

    /**
     * Runs of one source, newest first, in pages of at most $limit runs.
     */
    public function runsOfSource(string $sourceId, int $limit, ?string $cursor): RunPage;

    /**
     * The newest recorded errors of one source across its runs.
     *
     * @return list<RecordedError>
     */
    public function recentErrorsOfSource(string $sourceId, int $limit): array;

    /**
     * Bounded adapter health metrics per source (last 10 non-cancelled finished
     * runs plus the latest complete succeeded run).
     *
     * @param  list<string>  $sourceIds
     * @return array<string, SourceRunMetrics>
     */
    public function metricsBySource(array $sourceIds): array;

    /**
     * Combined activity and adapter health metrics per source in a single query.
     *
     * @param  list<string>  $sourceIds
     * @return array<string, SourceRunOverview>
     */
    public function overviewBySource(array $sourceIds): array;
}

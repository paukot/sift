<?php

namespace App\Modules\Ingestion\Application\Contracts;

use App\Modules\Ingestion\Application\Data\NewIngestionError;
use App\Modules\Ingestion\Application\Data\NewIngestionRun;
use App\Modules\Ingestion\Application\Data\StartedRun;
use App\Modules\Ingestion\Domain\IngestionRun;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\RunCounts;
use DateTimeImmutable;

interface IngestionRunRepository
{
    /**
     * Insert the run, or return the existing one when the idempotency key is
     * taken. The unique index decides, so two concurrent callers get one row.
     */
    public function createOrGet(NewIngestionRun $run): StartedRun;

    public function findByKey(string $idempotencyKey): ?IngestionRun;

    public function latestCreatedAt(string $sourceId): ?DateTimeImmutable;

    /**
     * The not-before time the source's latest run left behind, if any. The
     * scheduler must not poll the source before it (a Retry-After hint).
     */
    public function retryNotBefore(string $sourceId): ?DateTimeImmutable;

    /**
     * Status of the source's most recently finished run, or null when no run
     * has finished. Runs still queued or running are ignored.
     */
    public function latestFinishedStatus(string $sourceId): ?IngestionRunStatus;

    /**
     * Forbid scheduled polls of the run's source before the given time. It
     * applies to a run in any status, since a finished run can carry a hint.
     */
    public function holdUntil(string $runId, DateTimeImmutable $notBefore): void;

    /**
     * Store the request and discovery counters of an unfinished run without
     * changing its status, so evidence of what was requested survives a crash.
     */
    public function saveCounts(string $runId, RunCounts $counts): void;

    /**
     * Mark the run running and store the adapter version. The first start time
     * is kept when a retried run starts again.
     */
    public function markRunning(string $runId, string $adapterVersion, DateTimeImmutable $startedAt): void;

    /**
     * Put an unfinished run back to queued after a retryable failure.
     */
    public function markQueued(string $runId, RunCounts $counts): void;

    /**
     * Give the run its final status. Only queued or running runs change; the
     * result tells whether this call finished the run.
     *
     * @param  array<string, scalar|null>  $metrics
     */
    public function finish(string $runId, IngestionRunStatus $status, RunCounts $counts, array $metrics, DateTimeImmutable $finishedAt): bool;

    /**
     * Store the error and raise the run's error counter in one transaction.
     */
    public function recordError(NewIngestionError $error): void;

    public function findById(string $runId): ?IngestionRun;

    /**
     * Read an unfinished run and lock its row until the surrounding
     * transaction ends, so two finishers of the same run take turns. Null when
     * the run is final or unknown. Must be called inside a transaction.
     */
    public function lockUnfinished(string $runId): ?IngestionRun;

    /**
     * Add keys to the run's metrics, replacing equal keys, without touching
     * its status or counters.
     *
     * @param  array<string, scalar|null>  $metrics
     */
    public function mergeMetrics(string $runId, array $metrics): void;

    /**
     * Add requests made by a detail fetch to the run's request counter.
     */
    public function incrementRequests(string $runId, int $by): void;

    /**
     * Atomically add integer deltas to whitelisted counters in metrics jsonb.
     *
     * @param  array<string, int>  $deltas
     */
    public function incrementMetrics(string $runId, array $deltas): void;

    /**
     * Unfinished runs whose discovery is over and that wait for their fetch
     * tasks (metrics.phase = fetching).
     *
     * @return list<IngestionRun>
     */
    public function fetchingRuns(): array;

    /**
     * Whether the source still has an unfinished run waiting for its fetch
     * tasks, so the scheduler does not start an overlapping run that would
     * supersede it and suppress lifecycle evaluation.
     */
    public function hasOpenFetchingRun(string $sourceId): bool;

    /**
     * Whether the source currently has any queued or running ingestion run.
     */
    public function hasUnfinishedRun(string $sourceId): bool;

    /**
     * Whether a later run of the same source is running or has already
     * finished with evidence (succeeded or partial). Lifecycle evidence of an
     * older run must not be applied after that.
     */
    public function hasSupersedingRun(IngestionRun $run): bool;
}

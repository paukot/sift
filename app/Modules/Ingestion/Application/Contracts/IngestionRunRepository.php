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
}

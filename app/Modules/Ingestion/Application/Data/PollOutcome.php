<?php

namespace App\Modules\Ingestion\Application\Data;

use App\Modules\Ingestion\Domain\IngestionRunStatus;

/**
 * What a poll attempt left behind, for the job that ran it.
 *
 * - finished: the run reached a final status;
 * - duplicate: the run was already final, so nothing was done;
 * - retry: a retryable failure happened and the run is queued again; the job
 *   must release itself, after the delay when one is given, else after the
 *   backoff of the counted attempt;
 * - deferred: our own throttle had no budget; the run is queued again and the
 *   job must release itself after the delay. It is not a counted attempt.
 */
final readonly class PollOutcome
{
    private function __construct(
        public string $runId,
        public IngestionRunStatus $status,
        public bool $duplicate,
        public bool $retry,
        public ?int $retryAfterSeconds,
        public int $attempt = 0,
        public bool $deferred = false,
    ) {}

    public static function finished(string $runId, IngestionRunStatus $status): self
    {
        return new self($runId, $status, false, false, null);
    }

    public static function duplicate(string $runId, IngestionRunStatus $status): self
    {
        return new self($runId, $status, true, false, null);
    }

    public static function retry(string $runId, ?int $retryAfterSeconds, int $attempt): self
    {
        return new self($runId, IngestionRunStatus::Queued, false, true, $retryAfterSeconds, $attempt);
    }

    public static function deferred(string $runId, int $retryAfterSeconds): self
    {
        return new self($runId, IngestionRunStatus::Queued, false, true, $retryAfterSeconds, deferred: true);
    }
}

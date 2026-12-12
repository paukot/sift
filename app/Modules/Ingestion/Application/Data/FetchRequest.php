<?php

namespace App\Modules\Ingestion\Application\Data;

/**
 * What a fetch job carries: identifiers only. The task, its source, the
 * policy and the URL are read from PostgreSQL when the job runs, so a kill
 * switch or a new policy version applies to jobs that are already queued.
 */
final readonly class FetchRequest
{
    public function __construct(
        public string $taskId,
        public string $runId,
        public string $correlationId,
    ) {}
}

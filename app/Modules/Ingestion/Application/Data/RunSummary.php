<?php

namespace App\Modules\Ingestion\Application\Data;

use App\Modules\Ingestion\Domain\IngestionRun;
use App\Modules\Ingestion\Domain\IngestionRunStatus;

/**
 * Plain facts about a run for presentation code, which may not use the domain.
 */
final readonly class RunSummary
{
    public function __construct(
        public string $runId,
        public string $status,
        public int $requests,
        public int $discovered,
        public int $errors,
        public bool $successful,
    ) {}

    public static function fromRun(IngestionRun $run): self
    {
        return new self(
            runId: $run->id,
            status: $run->status->value,
            requests: $run->counts->requests,
            discovered: $run->counts->discovered,
            errors: $run->errorCount,
            successful: in_array($run->status, [IngestionRunStatus::Succeeded, IngestionRunStatus::Partial], true),
        );
    }
}

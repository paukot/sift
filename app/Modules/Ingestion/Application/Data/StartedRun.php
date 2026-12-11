<?php

namespace App\Modules\Ingestion\Application\Data;

use App\Modules\Ingestion\Domain\IngestionRun;

/**
 * Result of starting a run: the run row, and whether this call created it.
 * A duplicate call for the same idempotency key gets the existing run.
 */
final readonly class StartedRun
{
    public function __construct(
        public IngestionRun $run,
        public bool $created,
    ) {}
}

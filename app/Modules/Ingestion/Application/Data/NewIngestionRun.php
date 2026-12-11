<?php

namespace App\Modules\Ingestion\Application\Data;

use App\Modules\Ingestion\Domain\RunTrigger;

final readonly class NewIngestionRun
{
    public function __construct(
        public string $sourceId,
        public string $sourcePolicyId,
        public string $idempotencyKey,
        public RunTrigger $trigger,
        public string $correlationId,
    ) {}
}

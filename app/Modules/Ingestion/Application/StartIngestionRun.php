<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\IngestionRunRepository;
use App\Modules\Ingestion\Application\Data\NewIngestionRun;
use App\Modules\Ingestion\Application\Data\StartedRun;
use App\Modules\Ingestion\Domain\RunSlot;
use App\Modules\Sources\Application\Data\SourceIdentity;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Shared\Observability\CorrelationId;

/**
 * Opens the run of a slot. The idempotency key `source:{code}:{slot}` is
 * unique in the database, so a repeated call, a repeated scheduler tick or a
 * redelivered job gets the run that already exists instead of a second one.
 */
final readonly class StartIngestionRun
{
    public function __construct(private IngestionRunRepository $runs) {}

    public function __invoke(SourceIdentity $source, SourcePolicy $policy, RunSlot $slot, CorrelationId $correlationId): StartedRun
    {
        return $this->runs->createOrGet(new NewIngestionRun(
            sourceId: $source->id,
            sourcePolicyId: $policy->policyId,
            idempotencyKey: $slot->idempotencyKey($source->code),
            trigger: $slot->trigger(),
            correlationId: $correlationId->value,
        ));
    }
}

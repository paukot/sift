<?php

namespace App\Modules\Ingestion\Infrastructure\Persistence;

use App\Modules\Ingestion\Domain\IngestionRun;
use App\Modules\Ingestion\Domain\RunCounts;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;

/**
 * Builds the run read model from its row. Shared by the run repository and the
 * read-only run reader so both describe a run identically.
 */
final class IngestionRunMapper
{
    public function toDomain(IngestionRunRecord $record): IngestionRun
    {
        return new IngestionRun(
            id: $record->id,
            sourceId: $record->source_id,
            sourcePolicyId: $record->source_policy_id,
            idempotencyKey: $record->idempotency_key,
            trigger: $record->trigger,
            status: $record->status,
            correlationId: $record->correlation_id,
            adapterVersion: $record->adapter_version,
            counts: new RunCounts(
                requests: $record->requests_count,
                discovered: $record->discovered_count,
                created: $record->created_count,
                changed: $record->changed_count,
                unchanged: $record->unchanged_count,
                missing: $record->missing_count,
            ),
            errorCount: $record->error_count,
            startedAt: $record->started_at?->toDateTimeImmutable(),
            finishedAt: $record->finished_at?->toDateTimeImmutable(),
            createdAt: $record->created_at->toDateTimeImmutable(),
            metrics: $record->metrics,
        );
    }
}

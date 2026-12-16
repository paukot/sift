<?php

namespace App\Modules\Ingestion\Domain;

use DateTimeImmutable;

/**
 * Read model of one ingestion run row.
 */
final readonly class IngestionRun
{
    /**
     * @param  array<string, scalar|null>  $metrics
     */
    public function __construct(
        public string $id,
        public string $sourceId,
        public string $sourcePolicyId,
        public string $idempotencyKey,
        public RunTrigger $trigger,
        public IngestionRunStatus $status,
        public string $correlationId,
        public ?string $adapterVersion,
        public RunCounts $counts,
        public int $errorCount,
        public ?DateTimeImmutable $startedAt,
        public ?DateTimeImmutable $finishedAt,
        public DateTimeImmutable $createdAt,
        public array $metrics = [],
    ) {}

    /**
     * Whether the run came from a forced slot (see RunSlot), which its key records.
     */
    public function ignoresPollingWindow(): bool
    {
        return preg_match('/^source:[a-z0-9_]+:forced:/', $this->idempotencyKey) === 1;
    }
}

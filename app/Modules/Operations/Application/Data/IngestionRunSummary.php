<?php

namespace App\Modules\Operations\Application\Data;

use App\Modules\Ingestion\Domain\IngestionRun;
use DateTimeImmutable;

/**
 * One ingestion run as the operations pages show it.
 */
final readonly class IngestionRunSummary
{
    public function __construct(
        public string $id,
        public string $status,
        public string $trigger,
        public bool $inProgress,
        public ?string $adapterVersion,
        public string $correlationId,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $startedAt,
        public ?DateTimeImmutable $finishedAt,
        public int $requests,
        public int $discovered,
        public int $created,
        public int $changed,
        public int $unchanged,
        public int $missing,
        public int $errors,
    ) {}

    public static function fromRun(IngestionRun $run): self
    {
        return new self(
            id: $run->id,
            status: $run->status->value,
            trigger: $run->trigger->value,
            inProgress: ! $run->status->isTerminal(),
            adapterVersion: $run->adapterVersion,
            correlationId: $run->correlationId,
            createdAt: $run->createdAt,
            startedAt: $run->startedAt,
            finishedAt: $run->finishedAt,
            requests: $run->counts->requests,
            discovered: $run->counts->discovered,
            created: $run->counts->created,
            changed: $run->counts->changed,
            unchanged: $run->counts->unchanged,
            missing: $run->counts->missing,
            errors: $run->errorCount,
        );
    }
}

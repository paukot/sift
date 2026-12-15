<?php

namespace App\Modules\Ingestion\Application\Data;

use App\Modules\Ingestion\Domain\QuarantineStage;
use App\Modules\Ingestion\Domain\QuarantineStatus;
use DateTimeImmutable;

final readonly class QuarantinedItem
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public string $id,
        public string $sourceId,
        public string $runId,
        public ?string $externalId,
        public ?string $url,
        public QuarantineStage $stage,
        public string $failureCategory,
        public string $reasonCode,
        public string $message,
        public array $context,
        public ?string $contentHash,
        public ?string $rawRecordId,
        public QuarantineStatus $status,
        public int $occurrences,
        public DateTimeImmutable $firstSeenAt,
        public DateTimeImmutable $lastSeenAt,
        public ?DateTimeImmutable $resolvedAt,
        public ?string $resolvedByRunId,
        public ?string $resolutionNote,
    ) {}
}

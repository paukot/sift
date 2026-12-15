<?php

namespace App\Modules\Ingestion\Application\Data;

use App\Modules\Ingestion\Domain\QuarantineStage;

/**
 * Input to QuarantineRecord. Everything stored is sanitized: never pass
 * raw response bodies, descriptions, personal data or URLs with queries.
 */
final readonly class QuarantineEntry
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public string $sourceId,
        public string $runId,
        public ?string $externalId,
        public ?string $url,
        public QuarantineStage $stage,
        public string $failureCategory,
        public string $reasonCode,
        public string $message,
        public array $context = [],
        public ?string $contentHash = null,
        public ?string $rawRecordId = null,
    ) {}
}

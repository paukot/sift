<?php

namespace App\Modules\Ingestion\Application\Data;

use DateTimeImmutable;

/**
 * A sanitized failure to store. Build it through RecordIngestionError, which
 * strips secrets and bounds the sizes.
 */
final readonly class NewIngestionError
{
    /**
     * @param  array<array-key, mixed>  $context
     */
    public function __construct(
        public string $runId,
        public string $failureCategory,
        public string $code,
        public string $message,
        public bool $retryable,
        public DateTimeImmutable $occurredAt,
        public ?string $listingReference = null,
        public array $context = [],
    ) {}
}

<?php

namespace App\Modules\Ingestion\Application\Data;

use DateTimeImmutable;

/**
 * A stored, already sanitized ingestion error with the run it belongs to.
 */
final readonly class RecordedError
{
    public function __construct(
        public string $runId,
        public string $failureCategory,
        public string $code,
        public string $message,
        public bool $retryable,
        public ?string $listingReference,
        public DateTimeImmutable $occurredAt,
    ) {}
}

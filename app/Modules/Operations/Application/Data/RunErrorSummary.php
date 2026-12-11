<?php

namespace App\Modules\Operations\Application\Data;

use DateTimeImmutable;

/**
 * A recorded ingestion error. The message is already sanitized by ingestion
 * and is shown as plain text.
 */
final readonly class RunErrorSummary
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

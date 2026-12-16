<?php

namespace App\Modules\Summaries\Application\Data;

use App\Modules\Summaries\Domain\SummaryJobStatus;
use DateTimeImmutable;

/**
 * One stored summary work item. It holds identity and accounting only, never
 * the input text.
 */
final readonly class SummaryJob
{
    public function __construct(
        public string $id,
        public string $listingId,
        public string $snapshotId,
        public string $cacheKey,
        public string $inputHash,
        public SummaryJobStatus $status,
        public int $attempts,
        public ?string $errorCode,
        public ?DateTimeImmutable $notBefore,
        public DateTimeImmutable $updatedAt,
    ) {}
}

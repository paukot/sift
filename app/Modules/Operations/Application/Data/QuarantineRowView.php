<?php

namespace App\Modules\Operations\Application\Data;

use DateTimeImmutable;

final readonly class QuarantineRowView
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public string $id,
        public string $sourceCode,
        public string $sourceName,
        public string $runId,
        public ?string $externalId,
        public ?string $url,
        public string $stage,
        public string $failureCategory,
        public string $reasonCode,
        public string $message,
        public array $context,
        public int $occurrences,
        public DateTimeImmutable $firstSeenAt,
        public DateTimeImmutable $lastSeenAt,
    ) {}
}

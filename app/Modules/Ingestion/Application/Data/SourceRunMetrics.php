<?php

namespace App\Modules\Ingestion\Application\Data;

use DateTimeImmutable;

final readonly class SourceRunMetrics
{
    public function __construct(
        public int $recentRunsTotal,
        public int $recentRunsSucceeded,
        public int $recentParseFailures,
        public ?DateTimeImmutable $lastCompleteRunAt,
    ) {}

    public static function empty(): self
    {
        return new self(0, 0, 0, null);
    }
}

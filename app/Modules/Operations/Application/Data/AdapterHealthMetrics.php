<?php

namespace App\Modules\Operations\Application\Data;

use DateTimeImmutable;

final readonly class AdapterHealthMetrics
{
    public function __construct(
        public int $recentRunsTotal,
        public int $recentRunsSucceeded,
        public int $recentParseFailures,
        public int $openQuarantineCount,
        public ?DateTimeImmutable $lastCompleteRunAt,
    ) {}
}

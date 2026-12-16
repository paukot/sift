<?php

namespace App\Modules\Analytics\Application\Data;

use DateTimeImmutable;

/**
 * One dashboard with the context every chart on it must disclose (docs/08,
 * section 1): the date range and the day the point-in-time figures are taken
 * from, the timezone, the filters and count basis, when the facts were built,
 * and which included sources had gaps.
 */
final readonly class Report
{
    /**
     * @param  string|null  $asOf  latest built day in the range, null when nothing is built
     * @param  list<array{code: string, name: string, gapDays: int}>  $sources
     * @param  list<Chart>  $charts
     */
    public function __construct(
        public ReportFilters $filters,
        public ?string $asOf,
        public string $timezone,
        public ?DateTimeImmutable $refreshedAt,
        public string $version,
        public int $builtDays,
        public array $sources,
        public array $charts,
    ) {}
}

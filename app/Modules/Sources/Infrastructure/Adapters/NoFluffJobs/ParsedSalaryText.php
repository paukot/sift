<?php

namespace App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs;

/**
 * Normalized numeric salary bounds, ISO currency code, and period extracted
 * from a No Fluff Jobs card salary string.
 */
final readonly class ParsedSalaryText
{
    public function __construct(
        public ?int $minMinor,
        public ?int $maxMinor,
        public string $currency,
        public string $period,
    ) {}
}

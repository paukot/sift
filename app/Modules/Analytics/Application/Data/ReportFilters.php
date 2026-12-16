<?php

namespace App\Modules\Analytics\Application\Data;

use App\Modules\Analytics\Domain\CountBasis;

/**
 * What a report is about. Dates are days (Y-m-d) in the reporting timezone,
 * both included. A null dimension means "any"; `unknown` is a value of its own.
 */
final readonly class ReportFilters
{
    public function __construct(
        public string $from,
        public string $to,
        public CountBasis $basis = CountBasis::Vacancies,
        public ?string $sourceCode = null,
        public ?string $roleCode = null,
        public ?string $seniorityCode = null,
        public ?string $workMode = null,
    ) {}
}

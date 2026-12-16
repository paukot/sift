<?php

namespace App\Modules\Analytics\Application\Data;

use App\Modules\Analytics\Domain\ReportSection;

final readonly class ReportQuery
{
    public function __construct(
        public ReportSection $section,
        public ReportFilters $filters,
    ) {}
}

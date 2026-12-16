<?php

namespace App\Modules\Analytics\Application;

use App\Modules\Analytics\Application\Contracts\FactReader;
use App\Modules\Analytics\Application\Contracts\FactStore;
use App\Modules\Analytics\Application\Data\Report;
use App\Modules\Analytics\Application\Data\ReportFilters;
use App\Modules\Analytics\Application\Reports\DemandCharts;
use App\Modules\Analytics\Application\Reports\FunnelCharts;
use App\Modules\Analytics\Application\Reports\LocationCharts;
use App\Modules\Analytics\Application\Reports\OverviewCharts;
use App\Modules\Analytics\Application\Reports\QualityCharts;
use App\Modules\Analytics\Application\Reports\ReportContext;
use App\Modules\Analytics\Application\Reports\ReportLabels;
use App\Modules\Analytics\Application\Reports\SalaryCharts;
use App\Modules\Analytics\Application\Reports\SourceCharts;
use App\Modules\Analytics\Domain\FactsVersion;
use App\Modules\Analytics\Domain\ReportingCalendar;
use App\Modules\Analytics\Domain\ReportSection;

/**
 * One dashboard from the daily facts. A range with no built day has no charts
 * rather than charts of zeros.
 */
final readonly class BuildReport
{
    public function __construct(
        private FactStore $store,
        private FactReader $facts,
        private ReportLabels $labels,
        private ReportingCalendar $calendar,
        private OverviewCharts $overview,
        private DemandCharts $demand,
        private SalaryCharts $salary,
        private LocationCharts $location,
        private SourceCharts $sources,
        private FunnelCharts $funnel,
        private QualityCharts $quality,
    ) {}

    public function __invoke(string $userId, ReportSection $section, ReportFilters $filters): Report
    {
        $built = $this->store->builtDays($filters->from, $filters->to);

        if ($built === []) {
            return new Report($filters, null, $this->calendar->timezone, null, FactsVersion::CURRENT, 0, [], []);
        }

        $days = array_keys($built);
        $asOf = $days[count($days) - 1];
        $context = new ReportContext($userId, $filters, $asOf, $days, $this->facts->sourceHealth($filters->from, $filters->to, $filters->sourceCode), $this->labels, $this->calendar);
        $gaps = $context->gaps();
        $sources = [];

        foreach (array_unique(array_column($context->health, 'source_code')) as $code) {
            $sources[] = ['code' => $code, 'name' => $this->labels->source($code), 'gapDays' => count($gaps[$code] ?? [])];
        }

        $charts = match ($section) {
            ReportSection::Overview => ($this->overview)($context),
            ReportSection::Demand => ($this->demand)($context),
            ReportSection::Salary => ($this->salary)($context),
            ReportSection::Location => ($this->location)($context),
            ReportSection::Sources => ($this->sources)($context),
            ReportSection::Funnel => ($this->funnel)($context),
            ReportSection::Quality => ($this->quality)($context),
        };

        return new Report($filters, $asOf, $this->calendar->timezone, $built[$asOf], FactsVersion::CURRENT, count($days), $sources, $charts);
    }
}

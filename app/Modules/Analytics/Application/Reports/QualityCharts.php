<?php

namespace App\Modules\Analytics\Application\Reports;

use App\Modules\Analytics\Application\Contracts\FactReader;
use App\Modules\Analytics\Application\Data\Chart;
use App\Modules\Analytics\Application\Data\ReportFilters;

/**
 * Data-quality indicators of the selected slice (docs/08, section 7).
 */
final readonly class QualityCharts
{
    public function __construct(private FactReader $facts) {}

    /**
     * @return list<Chart>
     */
    public function __invoke(ReportContext $context): array
    {
        $filters = $context->filters;
        $totals = $this->facts->totalsByDay(new ReportFilters($context->asOf, $context->asOf, $filters->basis, $filters->sourceCode, $filters->roleCode, $filters->seniorityCode, $filters->workMode))[$context->asOf] ?? [];
        $total = $totals['active'] ?? 0;

        $known = [];

        foreach (['Role' => 'role_code', 'Seniority' => 'seniority_code', 'Work mode' => 'work_mode'] as $field => $dimension) {
            $known[$field] = $total - ($this->facts->breakdown($filters, $context->asOf, $dimension)['unknown']['active'] ?? 0);
        }

        $known['Location'] = $total - ($this->facts->terms($filters, $context->asOf, 'location')['unknown'] ?? 0);
        $known['Contract type'] = $total - ($this->facts->terms($filters, $context->asOf, 'contract')['unknown'] ?? 0);
        $known['Salary'] = $totals['salary_known'] ?? 0;

        $rows = [];

        foreach ($known as $field => $count) {
            $rows[] = ['field' => $field, 'known' => $count, 'unknown' => $total - $count, 'rate' => $context->share($count, $total)];
        }

        $merges = [];

        foreach ($this->facts->terms($filters, $context->asOf, 'merge') as $kind => $active) {
            $merges[] = ['kind' => ucfirst((string) $kind), 'active' => $active, 'share' => $context->share($active, $total)];
        }

        return [
            new Chart(
                'known_fields',
                "What is known on {$context->asOf}",
                [['key' => 'field', 'label' => 'Field'], ['key' => 'known', 'label' => 'Known'], ['key' => 'unknown', 'label' => 'Unknown'], ['key' => 'rate', 'label' => 'Known %']],
                $rows,
                $total,
                $context->sampleOf(),
            ),
            new Chart(
                'merges',
                "How vacancies were put together on {$context->asOf}",
                [['key' => 'kind', 'label' => 'Kind'], ['key' => 'active', 'label' => 'Active'], ['key' => 'share', 'label' => 'Share %']],
                $merges,
                $total,
                $context->sampleOf(),
                notes: ['With the listings basis, every posting stands alone.'],
            ),
            new Chart(
                'warnings',
                'Parsing problems',
                [['key' => 'measure', 'label' => 'Measure'], ['key' => 'value', 'label' => 'Value']],
                [
                    ['measure' => "Active with a normalization warning on {$context->asOf}", 'value' => $totals['with_warnings'] ?? 0],
                    ['measure' => 'Records quarantined in the range', 'value' => array_sum(array_column($context->health, 'quarantined'))],
                    ['measure' => 'Source-days not observed in the range', 'value' => array_sum(array_map(count(...), $context->gaps()))],
                ],
                $total,
                $context->sampleOf(),
                notes: $context->gapNotes(),
            ),
            SourceCharts::health($context),
        ];
    }
}

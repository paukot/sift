<?php

namespace App\Modules\Analytics\Application\Reports;

use App\Modules\Analytics\Application\Contracts\FactReader;
use App\Modules\Analytics\Application\Data\Chart;
use App\Modules\Analytics\Application\Data\ReportFilters;
use App\Modules\Analytics\Domain\Change;

/**
 * Role and skill demand (docs/08, section 2). Shares are of the vacancies or
 * listings the filters select, not of all term mentions (section 6).
 */
final readonly class DemandCharts
{
    private const TOP = 20;

    private const WINDOWS = [7, 30, 90];

    public function __construct(private FactReader $facts) {}

    /**
     * @return list<Chart>
     */
    public function __invoke(ReportContext $context): array
    {
        $total = $this->total($context, $context->asOf);
        $technologies = $this->facts->terms($context->filters, $context->asOf, 'technology');

        return [
            $this->roles($context, $total),
            $this->technologies($context, $technologies, $total),
            $this->technologyChange($context, $technologies, $total),
            $this->pairs($context, $total),
        ];
    }

    private function total(ReportContext $context, string $date): int
    {
        $filters = $context->filters;

        return $this->facts->totalsByDay(new ReportFilters($date, $date, $filters->basis, $filters->sourceCode, $filters->roleCode, $filters->seniorityCode, $filters->workMode))[$date]['active'] ?? 0;
    }

    private function roles(ReportContext $context, int $total): Chart
    {
        $rows = [];

        foreach ($this->facts->breakdown($context->filters, $context->asOf, 'role_code') as $code => $value) {
            $rows[] = ['role' => $context->labels->role((string) $code), 'active' => $value['active'], 'share' => $context->share($value['active'], $total)];
        }

        return new Chart(
            'roles',
            "Role families on {$context->asOf}",
            [['key' => 'role', 'label' => 'Role family'], ['key' => 'active', 'label' => 'Active'], ['key' => 'share', 'label' => 'Share %']],
            $rows,
            $total,
            $context->sampleOf(),
            Chart::BAR,
            'role',
            ['active'],
        );
    }

    /**
     * @param  array<string, int>  $technologies
     */
    private function technologies(ReportContext $context, array $technologies, int $total): Chart
    {
        $required = $this->facts->terms($context->filters, $context->asOf, 'technology_required');
        $rows = [];

        foreach (array_slice($technologies, 0, self::TOP, true) as $code => $active) {
            $rows[] = [
                'technology' => $context->labels->technology((string) $code),
                'active' => $active,
                'share' => $context->share($active, $total),
                'required' => $required[$code] ?? 0,
                'required_share' => $context->share($required[$code] ?? 0, $total),
            ];
        }

        return new Chart(
            'technologies',
            "Most requested technologies on {$context->asOf}",
            [['key' => 'technology', 'label' => 'Technology'], ['key' => 'active', 'label' => 'Naming it'], ['key' => 'share', 'label' => 'Share %'], ['key' => 'required', 'label' => 'Requiring it'], ['key' => 'required_share', 'label' => 'Required share %']],
            $rows,
            $total,
            $context->sampleOf(),
            Chart::BAR,
            'technology',
            ['active', 'required'],
            ['A source that does not mark a technology as required counts it under "naming it" only.'],
        );
    }

    /**
     * @param  array<string, int>  $technologies
     */
    private function technologyChange(ReportContext $context, array $technologies, int $total): Chart
    {
        $columns = [['key' => 'technology', 'label' => 'Technology'], ['key' => 'active', 'label' => $context->asOf]];
        $earlier = [];
        $small = false;

        foreach (self::WINDOWS as $window) {
            $day = $context->calendar->shift($context->asOf, -$window);
            // The comparison day may lie before the chosen range; it only has to be built.
            $built = $this->facts->totalsByDay(new ReportFilters($day, $day, $context->filters->basis));
            $earlier[$window] = $built === [] ? null : $this->facts->terms($context->filters, $day, 'technology');
            $columns[] = ['key' => "d{$window}", 'label' => "Change over {$window} days"];
        }

        $rows = [];

        foreach (array_slice($technologies, 0, self::TOP, true) as $code => $active) {
            $row = ['technology' => $context->labels->technology((string) $code), 'active' => $active];

            foreach (self::WINDOWS as $window) {
                if ($earlier[$window] === null) {
                    $row["d{$window}"] = '—';

                    continue;
                }

                $change = Change::between($earlier[$window][$code] ?? 0, $active);
                $small = $small || $change->smallBaseline;
                $percent = $change->percent === null ? 'new' : sprintf('%+.1f%%', $change->percent);
                $row["d{$window}"] = sprintf('%+d (%s)', $change->absolute, $percent).($change->smallBaseline ? ' *' : '');
            }

            $rows[] = $row;
        }

        return new Chart(
            'technology_change',
            'Technology trend',
            $columns,
            $rows,
            $total,
            $context->sampleOf(),
            notes: [
                '— means there are no facts for the earlier day.',
                ...($small ? ['* Small baseline (under '.Change::MINIMUM_BASELINE.'): read the change in numbers, not the percentage.'] : []),
                ...$context->gapNotes(),
            ],
        );
    }

    private function pairs(ReportContext $context, int $total): Chart
    {
        $rows = [];

        foreach (array_slice($this->facts->terms($context->filters, $context->asOf, 'technology_pair'), 0, self::TOP, true) as $pair => $active) {
            $rows[] = [
                'pair' => implode(' + ', array_map($context->labels->technology(...), explode(' + ', (string) $pair))),
                'active' => $active,
                'share' => $context->share($active, $total),
            ];
        }

        return new Chart(
            'technology_pairs',
            "Technologies asked for together on {$context->asOf}",
            [['key' => 'pair', 'label' => 'Pair'], ['key' => 'active', 'label' => 'Naming both'], ['key' => 'share', 'label' => 'Share %']],
            $rows,
            $total,
            $context->sampleOf(),
        );
    }
}

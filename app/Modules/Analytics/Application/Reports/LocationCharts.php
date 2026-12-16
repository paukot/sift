<?php

namespace App\Modules\Analytics\Application\Reports;

use App\Modules\Analytics\Application\Contracts\FactReader;
use App\Modules\Analytics\Application\Data\Chart;
use App\Modules\Analytics\Application\Data\ReportFilters;

/**
 * Location and work arrangement (docs/08, section 2). Unknown is always a
 * category of its own.
 */
final readonly class LocationCharts
{
    private const MODES = ['remote', 'hybrid', 'onsite', 'unknown'];

    public function __construct(private FactReader $facts) {}

    /**
     * @return list<Chart>
     */
    public function __invoke(ReportContext $context): array
    {
        $filters = $context->filters;
        $total = $this->facts->totalsByDay(new ReportFilters($context->asOf, $context->asOf, $filters->basis, $filters->sourceCode, $filters->roleCode, $filters->seniorityCode, $filters->workMode))[$context->asOf]['active'] ?? 0;

        return [
            $this->terms($context, 'locations', "Locations on {$context->asOf}", 'City', 'location', $total, static fn (string $code): string => $context->labels->location($code), Chart::BAR, ['A posting can name several cities, so the rows can add up to more than the total.']),
            $this->trend($context),
            $this->terms($context, 'office_frequency', "Stated office frequency on {$context->asOf}", 'Frequency', 'office_frequency', $total, static fn (string $value): string => $value === 'unknown' ? 'Unknown' : $value, notes: ['Hybrid and on-site only. Shares are of all, including remote.']),
            $this->terms($context, 'remote_scope', "Where remote roles may be done from on {$context->asOf}", 'Scope', 'remote_scope', $total, static fn (string $value): string => ucfirst($value), notes: ['Remote only, from the countries the source names. Shares are of all, including other work modes.']),
        ];
    }

    /**
     * @param  callable(string): string  $label
     * @param  list<string>  $notes
     */
    private function terms(ReportContext $context, string $id, string $title, string $heading, string $dimension, int $total, callable $label, string $kind = Chart::TABLE, array $notes = []): Chart
    {
        $rows = [];

        foreach ($this->facts->terms($context->filters, $context->asOf, $dimension) as $value => $active) {
            $rows[] = ['value' => $label((string) $value), 'active' => $active, 'share' => $context->share($active, $total)];
        }

        return new Chart(
            $id,
            $title,
            [['key' => 'value', 'label' => $heading], ['key' => 'active', 'label' => 'Active'], ['key' => 'share', 'label' => 'Share %']],
            $rows,
            $total,
            $context->sampleOf(),
            $kind,
            $kind === Chart::TABLE ? null : 'value',
            $kind === Chart::TABLE ? [] : ['active'],
            $notes,
        );
    }

    private function trend(ReportContext $context): Chart
    {
        $filters = $context->filters;
        $byMode = [];

        foreach (self::MODES as $mode) {
            if ($filters->workMode === null || $filters->workMode === $mode) {
                $byMode[$mode] = $this->facts->totalsByDay(new ReportFilters($filters->from, $filters->to, $filters->basis, $filters->sourceCode, $filters->roleCode, $filters->seniorityCode, $mode));
            }
        }

        $rows = [];

        foreach ($context->builtDays as $day) {
            $row = ['date' => $day];

            foreach ($byMode as $mode => $totals) {
                $row[$mode] = $totals[$day]['active'] ?? 0;
            }

            $rows[] = $row;
        }

        $columns = [['key' => 'date', 'label' => 'Day']];

        foreach (array_keys($byMode) as $mode) {
            $columns[] = ['key' => $mode, 'label' => $context->labels->workMode($mode)];
        }

        return new Chart(
            'work_mode_trend',
            'Work arrangement by day',
            $columns,
            $rows,
            array_sum(array_map(static fn (array $totals): int => $totals[$context->asOf]['active'] ?? 0, $byMode)),
            $context->sampleOf(),
            Chart::LINE,
            'date',
            array_keys($byMode),
            $context->gapNotes(),
        );
    }
}

<?php

namespace App\Modules\Analytics\Application\Reports;

use App\Modules\Analytics\Application\Contracts\FactReader;
use App\Modules\Analytics\Application\Data\Chart;
use App\Modules\Analytics\Application\Data\ReportFilters;
use App\Modules\Analytics\Domain\Change;
use App\Modules\Analytics\Domain\CountBasis;
use App\Modules\Analytics\Domain\RollingAverage;

/**
 * Market overview (docs/08, section 2).
 */
final readonly class OverviewCharts
{
    private const EMPTY = ['active' => 0, 'new' => 0, 'removed' => 0, 'reactivated' => 0, 'salary_known' => 0, 'with_warnings' => 0];

    public function __construct(private FactReader $facts) {}

    /**
     * @return list<Chart>
     */
    public function __invoke(ReportContext $context): array
    {
        $totals = $this->facts->totalsByDay($context->filters);
        $days = [];

        foreach ($context->builtDays as $day) {
            $days[$day] = $totals[$day] ?? self::EMPTY;
        }

        return [
            $this->active($context, $days),
            $this->flow($context, $days),
            $this->change($context, $days),
            $this->deduplication($context),
            $this->workModes($context),
            $this->seniority($context),
            $this->contracts($context),
        ];
    }

    /**
     * @param  array<string, array<string, int>>  $days
     */
    private function active(ReportContext $context, array $days): Chart
    {
        $averages = RollingAverage::of(array_column($days, 'active'));
        $gaps = [];

        foreach ($context->gaps() as $code => $dates) {
            foreach ($dates as $date) {
                $gaps[$date][] = $context->labels->source($code);
            }
        }

        $rows = [];

        foreach (array_keys($days) as $index => $date) {
            $rows[] = ['date' => $date, 'active' => $days[$date]['active'], 'average' => $averages[$index], 'gaps' => implode(', ', $gaps[$date] ?? [])];
        }

        return new Chart(
            'active',
            'Active by day',
            [['key' => 'date', 'label' => 'Day'], ['key' => 'active', 'label' => 'Active'], ['key' => 'average', 'label' => '7-day average'], ['key' => 'gaps', 'label' => 'Not observed']],
            $rows,
            $days[$context->asOf]['active'],
            $context->sampleOf(),
            Chart::LINE,
            'date',
            ['active', 'average'],
            $context->gapNotes(),
        );
    }

    /**
     * @param  array<string, array<string, int>>  $days
     */
    private function flow(ReportContext $context, array $days): Chart
    {
        $rows = [];

        foreach ($days as $date => $totals) {
            $rows[] = ['date' => $date, 'new' => $totals['new'], 'removed' => $totals['removed'], 'reactivated' => $totals['reactivated']];
        }

        return new Chart(
            'flow',
            'New, removed and reactivated by day',
            [['key' => 'date', 'label' => 'Day'], ['key' => 'new', 'label' => 'New'], ['key' => 'removed', 'label' => 'Removed'], ['key' => 'reactivated', 'label' => 'Reactivated']],
            $rows,
            array_sum(array_column($rows, 'new')),
            'new '.$context->sampleOf(),
            Chart::BAR,
            'date',
            ['new', 'removed', 'reactivated'],
            ['A day is the day the app first saw or lost a posting, not the date the source claims.', ...$context->gapNotes()],
        );
    }

    /**
     * @param  array<string, array<string, int>>  $days
     */
    private function change(ReportContext $context, array $days): Chart
    {
        $first = $context->builtDays[0];
        $rows = [];
        $small = false;

        foreach (['active' => 'Active', 'salary_known' => 'Active with a stated salary'] as $key => $label) {
            $change = Change::between($days[$first][$key], $days[$context->asOf][$key]);
            $small = $small || $change->smallBaseline;
            $rows[] = [
                'measure' => $label,
                'before' => $change->before,
                'after' => $change->after,
                'change' => $change->absolute,
                'percent' => $change->percent === null ? '—' : sprintf('%+.1f%%', $change->percent).($change->smallBaseline ? ' *' : ''),
            ];
        }

        return new Chart(
            'change',
            "Change from {$first} to {$context->asOf}",
            [['key' => 'measure', 'label' => 'Measure'], ['key' => 'before', 'label' => $first], ['key' => 'after', 'label' => $context->asOf], ['key' => 'change', 'label' => 'Change'], ['key' => 'percent', 'label' => 'Percent']],
            $rows,
            $days[$context->asOf]['active'],
            $context->sampleOf(),
            notes: [
                ...($small ? ['* Small baseline (under '.Change::MINIMUM_BASELINE.'): read the change in numbers, not the percentage.'] : []),
                ...$context->gapNotes(),
            ],
        );
    }

    /**
     * Both count bases side by side, whichever the page is set to.
     */
    private function deduplication(ReportContext $context): Chart
    {
        $count = function (CountBasis $basis) use ($context): int {
            $filters = $context->filters;
            $totals = $this->facts->totalsByDay(new ReportFilters($context->asOf, $context->asOf, $basis, $filters->sourceCode, $filters->roleCode, $filters->seniorityCode, $filters->workMode));

            return $totals[$context->asOf]['active'] ?? 0;
        };

        $listings = $count(CountBasis::Listings);
        $vacancies = $count(CountBasis::Vacancies);

        return new Chart(
            'deduplication',
            'Postings and the vacancies behind them',
            [['key' => 'measure', 'label' => 'Measure'], ['key' => 'value', 'label' => 'Value']],
            [
                ['measure' => 'Active source listings', 'value' => $listings],
                ['measure' => 'Active vacancies', 'value' => $vacancies],
                ['measure' => 'Listings per vacancy', 'value' => $vacancies === 0 ? null : round($listings / $vacancies, 2)],
            ],
            $listings,
            'source listings',
        );
    }

    private function workModes(ReportContext $context): Chart
    {
        return $this->distribution($context, 'work_mode', 'Work arrangement', 'Work mode', array_map(
            static fn (array $value): int => $value['active'],
            $this->facts->breakdown($context->filters, $context->asOf, 'work_mode'),
        ), $context->labels->workMode(...));
    }

    private function seniority(ReportContext $context): Chart
    {
        return $this->distribution($context, 'seniority', 'Seniority', 'Seniority', array_map(
            static fn (array $value): int => $value['active'],
            $this->facts->breakdown($context->filters, $context->asOf, 'seniority_code'),
        ), $context->labels->seniority(...));
    }

    private function contracts(ReportContext $context): Chart
    {
        return $this->distribution($context, 'contract', 'Contract types', 'Contract', $this->facts->terms($context->filters, $context->asOf, 'contract'), $context->labels->contract(...), ['One posting can offer several contracts, so the rows add up to more than the total.']);
    }

    /**
     * @param  array<string, int>  $values
     * @param  callable(string): string  $label
     * @param  list<string>  $notes
     */
    private function distribution(ReportContext $context, string $id, string $title, string $heading, array $values, callable $label, array $notes = []): Chart
    {
        $total = $this->facts->totalsByDay(new ReportFilters($context->asOf, $context->asOf, $context->filters->basis, $context->filters->sourceCode, $context->filters->roleCode, $context->filters->seniorityCode, $context->filters->workMode))[$context->asOf]['active'] ?? 0;
        $rows = [];

        foreach ($values as $code => $active) {
            $rows[] = ['value' => $label((string) $code), 'active' => $active, 'share' => $context->share($active, $total)];
        }

        return new Chart(
            $id,
            "{$title} on {$context->asOf}",
            [['key' => 'value', 'label' => $heading], ['key' => 'active', 'label' => 'Active'], ['key' => 'share', 'label' => 'Share %']],
            $rows,
            $total,
            $context->sampleOf(),
            Chart::BAR,
            'value',
            ['active'],
            $notes,
        );
    }
}

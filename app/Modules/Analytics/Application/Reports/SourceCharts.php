<?php

namespace App\Modules\Analytics\Application\Reports;

use App\Modules\Analytics\Application\Contracts\FactReader;
use App\Modules\Analytics\Application\Data\Chart;
use App\Modules\Analytics\Application\Data\ReportFilters;
use App\Modules\Analytics\Domain\CountBasis;

/**
 * Source coverage (docs/08, section 2). Overlap counts vacancies with a live
 * posting on both sources (section 6); the page's count basis does not apply to
 * it.
 */
final readonly class SourceCharts
{
    public function __construct(private FactReader $facts) {}

    /**
     * @return list<Chart>
     */
    public function __invoke(ReportContext $context): array
    {
        $sets = $this->sourceSets($context);

        return [
            $this->coverage($context, $sets),
            $this->overlap($context, $sets),
            self::health($context),
        ];
    }

    /**
     * How many vacancies are live on exactly each combination of sources.
     *
     * @return array<string, int> by `code+code`
     */
    private function sourceSets(ReportContext $context): array
    {
        $filters = $context->filters;

        return $this->facts->terms(new ReportFilters($context->asOf, $context->asOf, CountBasis::Vacancies, null, $filters->roleCode, $filters->seniorityCode, $filters->workMode), $context->asOf, 'sources');
    }

    /**
     * @param  array<string, int>  $sets
     */
    private function coverage(ReportContext $context, array $sets): Chart
    {
        $filters = $context->filters;
        $gaps = $context->gaps();
        $rows = [];
        $sample = 0;

        foreach ($context->labels->sources() as $code => $name) {
            $totals = fn (CountBasis $basis): array => $this->facts->totalsByDay(new ReportFilters($context->asOf, $context->asOf, $basis, $code, $filters->roleCode, $filters->seniorityCode, $filters->workMode))[$context->asOf] ?? [];
            $listings = $totals(CountBasis::Listings);
            $vacancies = $totals(CountBasis::Vacancies)['active'] ?? 0;
            $health = array_filter($context->health, static fn (array $row): bool => $row['source_code'] === $code);

            if (($listings['active'] ?? 0) === 0 && $health === []) {
                continue;
            }

            $sample += $listings['active'] ?? 0;
            $succeeded = array_column(array_filter($health, static fn (array $row): bool => $row['succeeded'] > 0), 'date');
            $rows[] = [
                'source' => $name,
                'listings' => $listings['active'] ?? 0,
                'vacancies' => $vacancies,
                'only_here' => $sets[$code] ?? 0,
                'salary_rate' => $context->share($listings['salary_known'] ?? 0, $listings['active'] ?? 0),
                'warnings' => $listings['with_warnings'] ?? 0,
                'quarantined' => array_sum(array_column($health, 'quarantined')),
                'gap_days' => count($gaps[$code] ?? []),
                'last_success' => $succeeded === [] ? '—' : max($succeeded),
            ];
        }

        return new Chart(
            'source_coverage',
            "Coverage by source on {$context->asOf}",
            [
                ['key' => 'source', 'label' => 'Source'],
                ['key' => 'listings', 'label' => 'Listings'],
                ['key' => 'vacancies', 'label' => 'Vacancies'],
                ['key' => 'only_here', 'label' => 'Only here'],
                ['key' => 'salary_rate', 'label' => 'Salary stated %'],
                ['key' => 'warnings', 'label' => 'With parse warnings'],
                ['key' => 'quarantined', 'label' => 'Quarantined in range'],
                ['key' => 'gap_days', 'label' => 'Days not observed'],
                ['key' => 'last_success', 'label' => 'Last successful day'],
            ],
            $rows,
            $sample,
            'source listings',
            notes: $context->gapNotes(),
        );
    }

    /**
     * @param  array<string, int>  $sets
     */
    private function overlap(ReportContext $context, array $sets): Chart
    {
        $codes = array_keys($context->labels->sources());
        $selected = $context->filters->sourceCode;
        $rows = [];

        foreach ($codes as $index => $first) {
            foreach (array_slice($codes, $index + 1) as $second) {
                if ($selected !== null && $selected !== $first && $selected !== $second) {
                    continue;
                }

                $shared = 0;
                $either = 0;

                foreach ($sets as $set => $count) {
                    $members = explode('+', (string) $set);
                    $onFirst = in_array($first, $members, true);
                    $onSecond = in_array($second, $members, true);
                    $shared += $onFirst && $onSecond ? $count : 0;
                    $either += $onFirst || $onSecond ? $count : 0;
                }

                if ($shared > 0) {
                    $rows[] = ['pair' => $context->labels->source($first).' + '.$context->labels->source($second), 'shared' => $shared, 'either' => $either, 'jaccard' => $context->share($shared, $either)];
                }
            }
        }

        return new Chart(
            'source_overlap',
            "Vacancies posted on two sources on {$context->asOf}",
            [['key' => 'pair', 'label' => 'Sources'], ['key' => 'shared', 'label' => 'On both'], ['key' => 'either', 'label' => 'On either'], ['key' => 'jaccard', 'label' => 'Overlap (Jaccard) %']],
            $rows,
            array_sum($sets),
            'vacancies',
        );
    }

    /**
     * Day by day, what each source delivered: the source-health report.
     */
    public static function health(ReportContext $context): Chart
    {
        $days = [];
        $codes = [];

        foreach ($context->health as $row) {
            $codes[$row['source_code']] = true;
            $days[$row['date']][$row['source_code']] = match ($row['status']) {
                'ok' => 'OK',
                'partial' => 'Partly failed',
                'gap' => 'Not observed',
                default => 'Not run yet',
            }." ({$row['succeeded']}/{$row['runs']})";
        }

        $columns = [['key' => 'date', 'label' => 'Day']];

        foreach (array_keys($codes) as $code) {
            $columns[] = ['key' => (string) $code, 'label' => $context->labels->source((string) $code)];
        }

        $rows = [];

        foreach ($days as $date => $statuses) {
            $row = ['date' => (string) $date];

            foreach (array_keys($codes) as $code) {
                $row[(string) $code] = $statuses[$code] ?? '—';
            }

            $rows[] = $row;
        }

        return new Chart(
            'source_health',
            'Source health by day (successful runs / runs)',
            $columns,
            $rows,
            array_sum(array_column($context->health, 'runs')),
            'ingestion runs',
            notes: $context->gapNotes(),
        );
    }
}

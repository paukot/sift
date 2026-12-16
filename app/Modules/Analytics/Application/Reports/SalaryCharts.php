<?php

namespace App\Modules\Analytics\Application\Reports;

use App\Modules\Analytics\Application\Contracts\FactReader;
use App\Modules\Analytics\Application\Data\Chart;
use App\Modules\Analytics\Application\Data\ReportFilters;
use App\Modules\Analytics\Domain\SalaryDistribution;

/**
 * Salary (docs/08, section 2). Every distribution is of one contract, currency,
 * period and tax basis; nothing is converted or combined across them.
 */
final readonly class SalaryCharts
{
    /** How many contexts get their own histogram. */
    private const HISTOGRAMS = 4;

    private const BUCKETS = 8;

    public function __construct(private FactReader $facts) {}

    /**
     * @return list<Chart>
     */
    public function __invoke(ReportContext $context): array
    {
        $contexts = [];
        $byRole = [];

        foreach ($this->facts->salaries($context->filters, $context->asOf) as $range) {
            $key = implode('|', [$range['contract'], $range['currency'], $range['period'], $range['tax_basis']]);
            $contexts[$key][] = $range;
            $byRole[$key.'|'.$range['role_code'].'|'.$range['seniority_code']][] = $range;
        }

        $bySize = static fn (array $a, array $b): int => array_sum(array_column($b, 'count')) <=> array_sum(array_column($a, 'count'));
        uasort($contexts, $bySize);
        uasort($byRole, $bySize);

        $charts = [$this->contexts($context, $contexts)];

        foreach (array_slice($contexts, 0, self::HISTOGRAMS, true) as $key => $ranges) {
            $charts[] = $this->histogram($context, (string) $key, $ranges);
        }

        return [...$charts, $this->byRole($context, $byRole), $this->disclosureByRole($context), $this->disclosureBySource($context)];
    }

    private function label(ReportContext $context, string $key): string
    {
        [$contract, $currency, $period, $taxBasis] = explode('|', $key);

        return implode(' · ', [
            $contract === 'unknown' ? 'Contract not stated' : $context->labels->contract($contract),
            $currency,
            'per '.$period,
            str_replace(['net_plus_vat', '_'], ['net + VAT', ' '], $taxBasis),
        ]);
    }

    /**
     * @param  array<string, non-empty-list<array{min: int|null, max: int|null, count: int}>>  $contexts
     */
    private function contexts(ReportContext $context, array $contexts): Chart
    {
        $rows = [];
        $sample = 0;

        foreach ($contexts as $key => $ranges) {
            $distribution = SalaryDistribution::of($ranges);
            $sample += $distribution->sample;
            $rows[] = ['context' => $this->label($context, (string) $key), ...$this->figures($distribution)];
        }

        return new Chart(
            'salary_contexts',
            "Stated salaries on {$context->asOf}",
            [['key' => 'context', 'label' => 'Context'], ...$this->figureColumns()],
            $rows,
            $sample,
            'stated salary ranges',
            notes: ['Only salaries the source states. Quartiles are of the middle of each range. Contexts are never converted or combined.'],
        );
    }

    /**
     * @param  non-empty-list<array{min: int|null, max: int|null, count: int}>  $ranges
     */
    private function histogram(ReportContext $context, string $key, array $ranges): Chart
    {
        $midpoints = [];

        foreach ($ranges as $range) {
            $low = $range['min'] ?? $range['max'] ?? 0;
            $high = $range['max'] ?? $range['min'] ?? 0;
            $midpoints[] = ['amount' => intdiv($low + $high, 200), 'count' => $range['count']];
        }

        $lowest = min(array_column($midpoints, 'amount'));
        $width = $this->bucketWidth(max(array_column($midpoints, 'amount')) - $lowest);
        $floor = intdiv($lowest, $width) * $width;
        $buckets = [];

        foreach ($midpoints as $midpoint) {
            $index = intdiv($midpoint['amount'] - $floor, $width);
            $buckets[$index] = ($buckets[$index] ?? 0) + $midpoint['count'];
        }

        $rows = [];

        for ($index = 0; $index <= max(array_keys($buckets)); $index++) {
            $from = $floor + $index * $width;
            $rows[] = ['range' => number_format($from, 0, '.', ' ').' – '.number_format($from + $width - 1, 0, '.', ' '), 'stated' => $buckets[$index] ?? 0];
        }

        return new Chart(
            'salary_'.substr(md5($key), 0, 8),
            $this->label($context, $key),
            [['key' => 'range', 'label' => 'Middle of the stated range'], ['key' => 'stated', 'label' => 'Count']],
            $rows,
            array_sum(array_column($midpoints, 'count')),
            'stated salary ranges',
            Chart::BAR,
            'range',
            ['stated'],
        );
    }

    /**
     * The narrowest round step (1, 2, 2.5 or 5 times a power of ten) that covers
     * the spread in a handful of buckets.
     */
    private function bucketWidth(int $spread): int
    {
        for ($magnitude = 1; ; $magnitude *= 10) {
            foreach ([1, 2, 2.5, 5] as $step) {
                $width = (int) ($step * $magnitude);

                if ($width >= 1 && $width * self::BUCKETS > $spread) {
                    return $width;
                }
            }
        }
    }

    /**
     * @param  array<string, non-empty-list<array{min: int|null, max: int|null, count: int}>>  $byRole
     */
    private function byRole(ReportContext $context, array $byRole): Chart
    {
        $rows = [];
        $sample = 0;

        foreach ($byRole as $key => $ranges) {
            [$contract, $currency, $period, $taxBasis, $role, $seniority] = explode('|', (string) $key);
            $distribution = SalaryDistribution::of($ranges);
            $sample += $distribution->sample;
            $rows[] = [
                'role' => $context->labels->role($role),
                'seniority' => $context->labels->seniority($seniority),
                'context' => $this->label($context, implode('|', [$contract, $currency, $period, $taxBasis])),
                ...$this->figures($distribution),
            ];
        }

        return new Chart(
            'salary_by_role',
            "Stated salaries by role and seniority on {$context->asOf}",
            [['key' => 'role', 'label' => 'Role'], ['key' => 'seniority', 'label' => 'Seniority'], ['key' => 'context', 'label' => 'Context'], ...$this->figureColumns()],
            $rows,
            $sample,
            'stated salary ranges',
        );
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    private function figureColumns(): array
    {
        return [
            ['key' => 'sample', 'label' => 'Sample'],
            ['key' => 'min', 'label' => 'Min'],
            ['key' => 'p25', 'label' => 'Lower quartile'],
            ['key' => 'median', 'label' => 'Median'],
            ['key' => 'p75', 'label' => 'Upper quartile'],
            ['key' => 'max', 'label' => 'Max'],
        ];
    }

    /**
     * @return array<string, int> amounts in major units
     */
    private function figures(SalaryDistribution $distribution): array
    {
        return [
            'sample' => $distribution->sample,
            'min' => intdiv($distribution->min, 100),
            'p25' => intdiv($distribution->lowerQuartile, 100),
            'median' => intdiv($distribution->median, 100),
            'p75' => intdiv($distribution->upperQuartile, 100),
            'max' => intdiv($distribution->max, 100),
        ];
    }

    private function disclosureByRole(ReportContext $context): Chart
    {
        $rows = [];
        $total = 0;

        foreach ($this->facts->breakdown($context->filters, $context->asOf, 'role_code') as $role => $value) {
            $total += $value['active'];
            $rows[] = ['role' => $context->labels->role((string) $role), 'active' => $value['active'], 'stated' => $value['salary_known'], 'rate' => $context->share($value['salary_known'], $value['active'])];
        }

        return new Chart(
            'disclosure_by_role',
            "Salary disclosure by role on {$context->asOf}",
            [['key' => 'role', 'label' => 'Role'], ['key' => 'active', 'label' => 'Active'], ['key' => 'stated', 'label' => 'With a salary'], ['key' => 'rate', 'label' => 'Disclosed %']],
            $rows,
            $total,
            $context->sampleOf(),
        );
    }

    private function disclosureBySource(ReportContext $context): Chart
    {
        $filters = $context->filters;
        $rows = [];
        $total = 0;

        foreach ($context->labels->sources() as $code => $name) {
            if ($filters->sourceCode !== null && $filters->sourceCode !== $code) {
                continue;
            }

            $totals = $this->facts->totalsByDay(new ReportFilters($context->asOf, $context->asOf, $filters->basis, $code, $filters->roleCode, $filters->seniorityCode, $filters->workMode))[$context->asOf] ?? null;

            if ($totals === null || $totals['active'] === 0) {
                continue;
            }

            $total += $totals['active'];
            $rows[] = ['source' => $name, 'active' => $totals['active'], 'stated' => $totals['salary_known'], 'rate' => $context->share($totals['salary_known'], $totals['active'])];
        }

        return new Chart(
            'disclosure_by_source',
            "Salary disclosure by source on {$context->asOf}",
            [['key' => 'source', 'label' => 'Source'], ['key' => 'active', 'label' => 'Active'], ['key' => 'stated', 'label' => 'With a salary'], ['key' => 'rate', 'label' => 'Disclosed %']],
            $rows,
            $total,
            $context->sampleOf(),
        );
    }
}

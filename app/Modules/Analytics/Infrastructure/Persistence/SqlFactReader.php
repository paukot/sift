<?php

namespace App\Modules\Analytics\Infrastructure\Persistence;

use App\Modules\Analytics\Application\Contracts\FactReader;
use App\Modules\Analytics\Application\Data\ReportFilters;
use App\Modules\Analytics\Domain\FactsVersion;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class SqlFactReader implements FactReader
{
    public function totalsByDay(ReportFilters $filters): array
    {
        $days = [];
        $rows = $this->scoped('daily_market_facts', $filters)
            ->whereBetween('date', [$filters->from, $filters->to])
            ->groupBy('date')
            ->orderBy('date')
            ->selectRaw('date, sum(active_count) AS active, sum(new_count) AS new, sum(removed_count) AS removed, sum(reactivated_count) AS reactivated, sum(salary_known_count) AS salary_known, sum(warning_count) AS with_warnings')
            ->get();

        foreach ($rows as $row) {
            $days[(string) $row->date] = [
                'active' => (int) $row->active,
                'new' => (int) $row->new,
                'removed' => (int) $row->removed,
                'reactivated' => (int) $row->reactivated,
                'salary_known' => (int) $row->salary_known,
                'with_warnings' => (int) $row->with_warnings,
            ];
        }

        return $days;
    }

    public function breakdown(ReportFilters $filters, string $date, string $dimension): array
    {
        $values = [];
        $rows = $this->scoped('daily_market_facts', $filters)
            ->where('date', $date)
            ->groupBy($dimension)
            ->havingRaw('sum(active_count) > 0')
            ->selectRaw("{$dimension} AS value, sum(active_count) AS active, sum(salary_known_count) AS salary_known")
            ->orderByDesc('active')
            ->orderBy('value')
            ->get();

        foreach ($rows as $row) {
            $values[(string) $row->value] = ['active' => (int) $row->active, 'salary_known' => (int) $row->salary_known];
        }

        return $values;
    }

    public function terms(ReportFilters $filters, string $date, string $dimension): array
    {
        $terms = [];
        $rows = $this->scoped('daily_term_facts', $filters)
            ->where('date', $date)
            ->where('dimension', $dimension)
            ->groupBy('term')
            ->selectRaw('term, sum(active_count) AS active')
            ->orderByDesc('active')
            ->orderBy('term')
            ->get();

        foreach ($rows as $row) {
            $terms[(string) $row->term] = (int) $row->active;
        }

        return $terms;
    }

    public function salaries(ReportFilters $filters, string $date): array
    {
        return array_values($this->scoped('daily_salary_facts', $filters)
            ->where('date', $date)
            ->groupBy('currency', 'period', 'tax_basis', 'contract', 'role_code', 'seniority_code', 'amount_min_minor', 'amount_max_minor')
            ->selectRaw('currency, period, tax_basis, contract, role_code, seniority_code, amount_min_minor, amount_max_minor, sum(stated_count) AS stated')
            ->orderBy('currency')
            ->orderBy('contract')
            ->orderBy('role_code')
            ->orderBy('amount_min_minor')
            ->get()
            ->map(static fn (object $row): array => [
                'currency' => (string) $row->currency,
                'period' => (string) $row->period,
                'tax_basis' => (string) $row->tax_basis,
                'contract' => (string) $row->contract,
                'role_code' => (string) $row->role_code,
                'seniority_code' => (string) $row->seniority_code,
                'min' => $row->amount_min_minor === null ? null : (int) $row->amount_min_minor,
                'max' => $row->amount_max_minor === null ? null : (int) $row->amount_max_minor,
                'count' => (int) $row->stated,
            ])
            ->all());
    }

    public function sourceHealth(string $from, string $to, ?string $sourceCode): array
    {
        return array_values(DB::table('daily_source_health')
            ->where('aggregation_version', FactsVersion::CURRENT)
            ->whereBetween('date', [$from, $to])
            ->when($sourceCode !== null, fn (Builder $query) => $query->where('source_code', $sourceCode))
            ->orderByDesc('date')
            ->orderBy('source_code')
            ->get()
            ->map(static fn (object $row): array => [
                'date' => (string) $row->date,
                'source_code' => (string) $row->source_code,
                'status' => (string) $row->status,
                'runs' => (int) $row->runs_total,
                'succeeded' => (int) $row->runs_succeeded,
                'quarantined' => (int) $row->quarantined_count,
            ])
            ->all());
    }

    private function scoped(string $table, ReportFilters $filters): Builder
    {
        return DB::table($table)
            ->where('aggregation_version', FactsVersion::CURRENT)
            ->where('count_basis', $filters->basis->value)
            ->where('source_code', $filters->sourceCode ?? FactsVersion::ALL_SOURCES)
            ->when($filters->roleCode !== null, fn (Builder $query) => $query->where('role_code', $filters->roleCode))
            ->when($filters->seniorityCode !== null, fn (Builder $query) => $query->where('seniority_code', $filters->seniorityCode))
            ->when($filters->workMode !== null, fn (Builder $query) => $query->where('work_mode', $filters->workMode));
    }
}

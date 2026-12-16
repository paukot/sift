<?php

namespace App\Modules\Analytics\Application\Contracts;

use App\Modules\Analytics\Application\Data\ReportFilters;

/**
 * Reads daily facts of the current version. Every method applies the count
 * basis, source, role, seniority and work mode of the filters.
 */
interface FactReader
{
    /**
     * Totals by day within the range.
     *
     * @return array<string, array{active: int, new: int, removed: int, reactivated: int, salary_known: int, with_warnings: int}>
     */
    public function totalsByDay(ReportFilters $filters): array;

    /**
     * Counts on one day, grouped by a market dimension.
     *
     * @param  'role_code'|'seniority_code'|'work_mode'  $dimension
     * @return array<string, array{active: int, salary_known: int}> by value, largest first
     */
    public function breakdown(ReportFilters $filters, string $date, string $dimension): array;

    /**
     * Active counts on one day by term of one kind.
     *
     * @return array<string, int> by term, largest first
     */
    public function terms(ReportFilters $filters, string $date, string $dimension): array;

    /**
     * The stated salary ranges of the vacancies or listings active on one day,
     * each with how many share it.
     *
     * @return list<array{currency: string, period: string, tax_basis: string, contract: string, role_code: string, seniority_code: string, min: int|null, max: int|null, count: int}>
     */
    public function salaries(ReportFilters $filters, string $date): array;

    /**
     * How each source behaved on each day of the range.
     *
     * @return list<array{date: string, source_code: string, status: string, runs: int, succeeded: int, quarantined: int}>
     */
    public function sourceHealth(string $from, string $to, ?string $sourceCode): array;
}

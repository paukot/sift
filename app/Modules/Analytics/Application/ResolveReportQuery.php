<?php

namespace App\Modules\Analytics\Application;

use App\Modules\Analytics\Application\Data\ReportFilters;
use App\Modules\Analytics\Application\Data\ReportQuery;
use App\Modules\Analytics\Application\Reports\ReportLabels;
use App\Modules\Analytics\Domain\CountBasis;
use App\Modules\Analytics\Domain\ReportingCalendar;
use App\Modules\Analytics\Domain\ReportSection;

/**
 * Turns the values of a dashboard address into a query, with its defaults: the
 * overview of the last 30 days, counted in vacancies.
 */
final readonly class ResolveReportQuery
{
    public const DEFAULT_DAYS = 30;

    public const MAXIMUM_DAYS = 400;

    public const WORK_MODES = ['remote', 'hybrid', 'onsite', 'unknown'];

    public function __construct(
        private BuildDailyFacts $facts,
        private ReportingCalendar $calendar,
        private ReportLabels $labels,
    ) {}

    /**
     * @return list<string>
     */
    public static function sections(): array
    {
        return array_column(ReportSection::cases(), 'value');
    }

    /**
     * @return list<string>
     */
    public static function bases(): array
    {
        return array_column(CountBasis::cases(), 'value');
    }

    /**
     * @param  array<string, mixed>  $input  validated address values
     */
    public function __invoke(array $input): ReportQuery
    {
        $value = static fn (string $key): ?string => isset($input[$key]) && $input[$key] !== '' ? (string) $input[$key] : null;
        $to = $value('to') ?? $this->facts->today();
        $from = $value('from') ?? $this->calendar->shift($to, 1 - self::DEFAULT_DAYS);

        return new ReportQuery(
            ReportSection::from($value('section') ?? ReportSection::Overview->value),
            new ReportFilters(
                $from,
                $to,
                CountBasis::from($value('basis') ?? CountBasis::Vacancies->value),
                $value('source'),
                $value('role'),
                $value('seniority'),
                $value('work_mode'),
            ),
        );
    }

    /**
     * The choices of every filter.
     *
     * @return array{sections: array<string, string>, sources: array<string, string>, roles: array<string, string>, seniorities: array<string, string>, workModes: array<string, string>, bases: array<string, string>}
     */
    public function options(): array
    {
        $workModes = [];

        foreach (self::WORK_MODES as $mode) {
            $workModes[$mode] = $this->labels->workMode($mode);
        }

        return [
            'sections' => array_combine(self::sections(), array_map(static fn (ReportSection $section): string => $section->label(), ReportSection::cases())),
            'sources' => $this->labels->sources(),
            'roles' => $this->labels->roles(),
            'seniorities' => $this->labels->seniorities(),
            'workModes' => $workModes,
            'bases' => [CountBasis::Vacancies->value => 'Vacancies (deduplicated)', CountBasis::Listings->value => 'Source listings'],
        ];
    }
}

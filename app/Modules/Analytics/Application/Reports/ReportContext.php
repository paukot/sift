<?php

namespace App\Modules\Analytics\Application\Reports;

use App\Modules\Analytics\Application\Data\ReportFilters;
use App\Modules\Analytics\Domain\ReportingCalendar;

/**
 * What every section builder starts from. `asOf` is the latest built day in the
 * range: point-in-time figures are taken from it.
 */
final readonly class ReportContext
{
    /**
     * @param  list<string>  $builtDays  oldest first, never empty
     * @param  list<array{date: string, source_code: string, status: string, runs: int, succeeded: int, quarantined: int}>  $health
     */
    public function __construct(
        public string $userId,
        public ReportFilters $filters,
        public string $asOf,
        public array $builtDays,
        public array $health,
        public ReportLabels $labels,
        public ReportingCalendar $calendar,
    ) {}

    public function sampleOf(): string
    {
        return $this->filters->basis->label();
    }

    public function share(int $part, int $whole): ?float
    {
        return $whole === 0 ? null : round($part / $whole * 100, 1);
    }

    /**
     * @return array<string, list<string>> days with no successful run, by source code
     */
    public function gaps(): array
    {
        $gaps = [];

        foreach ($this->health as $row) {
            if ($row['status'] === 'gap') {
                $gaps[$row['source_code']][] = $row['date'];
            }
        }

        return $gaps;
    }

    /**
     * The warning every chart over time carries when a source was not observed.
     *
     * @return list<string>
     */
    public function gapNotes(): array
    {
        $gaps = $this->gaps();

        if ($gaps === []) {
            return [];
        }

        $names = implode(', ', array_map(fn (string $code): string => $this->labels->source($code).' ('.count($gaps[$code]).' days)', array_keys($gaps)));

        return ["Not observed: {$names}. A drop on those days is not evidence that the market shrank."];
    }
}

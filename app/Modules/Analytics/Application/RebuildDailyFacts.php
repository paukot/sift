<?php

namespace App\Modules\Analytics\Application;

use App\Modules\Analytics\Domain\ReportingCalendar;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * The repair command of docs/08, section 5: recalculates a range of days from
 * source history, for example after a merge, a split or a change of rules.
 */
final readonly class RebuildDailyFacts
{
    public function __construct(
        private BuildDailyFacts $facts,
        private ReportingCalendar $calendar,
    ) {}

    /**
     * @param  string|null  $from  Y-m-d; the day of the first listing when null
     * @param  string|null  $to  Y-m-d; today when null
     * @param  callable(string): void  $built  called after each day
     *
     * @throws InvalidArgumentException when a date is not a day or the range is backwards
     */
    public function __invoke(?string $from, ?string $to, callable $built): int
    {
        $from ??= $this->facts->firstDay();

        if ($from === null) {
            return 0;
        }

        $to ??= $this->facts->today();

        foreach ([$from, $to] as $date) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

            if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
                throw new InvalidArgumentException("'{$date}' is not a date in the form YYYY-MM-DD.");
            }
        }

        if ($from > $to) {
            throw new InvalidArgumentException("The range starts ({$from}) after it ends ({$to}).");
        }

        $days = $this->calendar->days($from, $to);

        foreach ($days as $day) {
            $this->facts->day($day);
            $built($day);
        }

        return count($days);
    }
}

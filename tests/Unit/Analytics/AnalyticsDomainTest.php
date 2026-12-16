<?php

namespace Tests\Unit\Analytics;

use App\Modules\Analytics\Domain\Change;
use App\Modules\Analytics\Domain\ReportingCalendar;
use App\Modules\Analytics\Domain\RollingAverage;
use App\Modules\Analytics\Domain\SalaryDistribution;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class AnalyticsDomainTest extends TestCase
{
    public function test_a_change_over_a_small_baseline_is_flagged(): void
    {
        $small = Change::between(1, 3);
        $large = Change::between(20, 15);

        $this->assertSame([2, 200.0, true], [$small->absolute, $small->percent, $small->smallBaseline]);
        $this->assertSame([-5, -25.0, false], [$large->absolute, $large->percent, $large->smallBaseline]);
        $this->assertNull(Change::between(0, 4)->percent);
    }

    public function test_the_rolling_average_starts_only_with_a_full_window(): void
    {
        $this->assertSame([null, null, 2.0, 3.0], RollingAverage::of([1, 2, 3, 4], 3));
    }

    public function test_salary_quartiles_are_of_range_midpoints_and_extremes_of_the_stated_ends(): void
    {
        $distribution = SalaryDistribution::of([
            ['min' => 100, 'max' => 300, 'count' => 1],
            ['min' => 300, 'max' => 500, 'count' => 2],
            ['min' => null, 'max' => 800, 'count' => 1],
        ]);

        $this->assertSame(4, $distribution->sample);
        $this->assertSame([100, 800], [$distribution->min, $distribution->max]);
        // Midpoints 200, 400, 400, 800.
        $this->assertSame([350, 400, 500], [$distribution->lowerQuartile, $distribution->median, $distribution->upperQuartile]);
    }

    public function test_a_day_follows_the_reporting_timezone_also_when_the_clocks_change(): void
    {
        $calendar = new ReportingCalendar('Europe/Warsaw');

        $this->assertSame('2026-12-12', $calendar->dayOf(new DateTimeImmutable('2026-12-11 23:30:00+00:00')));
        $this->assertSame(23 * 3600, $calendar->end('2026-03-29')->getTimestamp() - $calendar->start('2026-03-29')->getTimestamp());
        $this->assertSame(['2026-12-31', '2027-01-01'], $calendar->days('2026-12-31', '2027-01-01'));
    }
}

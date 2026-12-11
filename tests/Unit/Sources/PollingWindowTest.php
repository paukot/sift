<?php

namespace Tests\Unit\Sources;

use App\Modules\Sources\Domain\PollingWindow;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PollingWindowTest extends TestCase
{
    private function warsawWorkingHours(): PollingWindow
    {
        return PollingWindow::workingHours();
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function instants(): array
    {
        return [
            'one minute before opening (winter)' => ['2026-12-11 06:59:00', false],
            'opening minute (winter)' => ['2026-12-11 07:00:00', true],
            'last open minute (winter)' => ['2026-12-11 16:59:59', true],
            'closing minute (winter)' => ['2026-12-11 17:00:00', false],
            'one minute before opening (summer)' => ['2026-07-15 05:59:00', false],
            'opening minute (summer)' => ['2026-07-15 06:00:00', true],
            'last open minute (summer)' => ['2026-07-15 15:59:00', true],
            'closing minute (summer)' => ['2026-07-15 16:00:00', false],
            'Saturday noon' => ['2026-12-12 11:00:00', false],
            'Sunday noon' => ['2026-12-13 11:00:00', false],
            'UTC midnight on a weekday' => ['2026-12-10 00:00:00', false],
            'UTC midnight to Saturday is Friday evening local' => ['2026-12-12 00:00:00', false],
            'Friday 17:30 UTC is already closed in winter' => ['2026-12-11 17:30:00', false],
            'Monday 07:00 UTC opens in winter' => ['2026-12-14 07:00:00', true],
            'Sunday of the October change' => ['2026-10-25 00:30:00', false],
            'Monday after the October change opens at 07:00 UTC' => ['2026-10-26 07:00:00', true],
            'Monday after the October change is closed at 06:00 UTC' => ['2026-10-26 06:00:00', false],
            'Monday after the March change opens at 06:00 UTC' => ['2027-03-29 06:00:00', true],
            'Monday after the March change is closed at 05:59 UTC' => ['2027-03-29 05:59:00', false],
        ];
    }

    #[DataProvider('instants')]
    public function test_it_is_open_between_local_start_inclusive_and_end_exclusive(string $utc, bool $open): void
    {
        $this->assertSame($open, $this->warsawWorkingHours()->contains(new DateTimeImmutable($utc.' UTC')), $utc);
    }

    public function test_the_boundary_minutes_in_local_time(): void
    {
        $window = $this->warsawWorkingHours();

        $this->assertFalse($window->contains(new DateTimeImmutable('2026-12-11 07:59:00', new \DateTimeZone('Europe/Warsaw'))));
        $this->assertTrue($window->contains(new DateTimeImmutable('2026-12-11 08:00:00', new \DateTimeZone('Europe/Warsaw'))));
        $this->assertTrue($window->contains(new DateTimeImmutable('2026-12-11 17:59:00', new \DateTimeZone('Europe/Warsaw'))));
        $this->assertFalse($window->contains(new DateTimeImmutable('2026-12-11 18:00:00', new \DateTimeZone('Europe/Warsaw'))));
    }

    public function test_the_next_opening_from_friday_evening_is_monday_morning_local_time(): void
    {
        $opening = $this->warsawWorkingHours()->nextOpening(new DateTimeImmutable('2026-12-11 17:00:00 UTC'));

        $this->assertSame('2026-12-14 07:00:00', $opening->format('Y-m-d H:i:s'));
        $this->assertSame('UTC', $opening->getTimezone()->getName());
    }

    public function test_the_next_opening_in_summer_time_is_six_utc(): void
    {
        $opening = $this->warsawWorkingHours()->nextOpening(new DateTimeImmutable('2026-07-17 16:00:00 UTC'));

        $this->assertSame('2026-07-20 06:00:00', $opening->format('Y-m-d H:i:s'));
    }

    public function test_the_next_opening_before_opening_is_the_same_morning(): void
    {
        $opening = $this->warsawWorkingHours()->nextOpening(new DateTimeImmutable('2026-12-11 03:00:00 UTC'));

        $this->assertSame('2026-12-11 07:00:00', $opening->format('Y-m-d H:i:s'));
    }

    public function test_the_next_opening_when_already_open_is_the_given_instant(): void
    {
        $at = new DateTimeImmutable('2026-12-11 10:15:00 UTC');

        $this->assertEquals($at, $this->warsawWorkingHours()->nextOpening($at));
        $this->assertSame(0, $this->warsawWorkingHours()->secondsUntilOpening($at));
    }

    public function test_the_next_opening_across_the_march_change_uses_the_new_offset(): void
    {
        $opening = $this->warsawWorkingHours()->nextOpening(new DateTimeImmutable('2027-03-26 17:00:00 UTC'));

        $this->assertSame('2027-03-29 06:00:00', $opening->format('Y-m-d H:i:s'));
    }

    public function test_the_next_opening_across_the_october_change_uses_the_new_offset(): void
    {
        $opening = $this->warsawWorkingHours()->nextOpening(new DateTimeImmutable('2026-10-23 16:00:00 UTC'));

        $this->assertSame('2026-10-26 07:00:00', $opening->format('Y-m-d H:i:s'));
    }

    public function test_seconds_until_opening(): void
    {
        $window = $this->warsawWorkingHours();

        $this->assertSame(60, $window->secondsUntilOpening(new DateTimeImmutable('2026-12-11 06:59:00 UTC')));
        $this->assertSame(
            (new DateTimeImmutable('2026-12-14 07:00:00 UTC'))->getTimestamp() - (new DateTimeImmutable('2026-12-12 12:00:00 UTC'))->getTimestamp(),
            $window->secondsUntilOpening(new DateTimeImmutable('2026-12-12 12:00:00 UTC')),
        );
    }

    public function test_open_seconds_between_skips_nights_and_weekends(): void
    {
        $window = $this->warsawWorkingHours();

        $this->assertSame(
            15 * 60 + 5 * 60,
            $window->openSecondsBetween(new DateTimeImmutable('2026-12-11 16:45:00 UTC'), new DateTimeImmutable('2026-12-14 07:05:00 UTC')),
        );
        $this->assertSame(
            600,
            $window->openSecondsBetween(new DateTimeImmutable('2026-12-11 10:00:00 UTC'), new DateTimeImmutable('2026-12-11 10:10:00 UTC')),
        );
        $this->assertSame(
            10 * 3600,
            $window->openSecondsBetween(new DateTimeImmutable('2026-12-11 00:00:00 UTC'), new DateTimeImmutable('2026-12-11 23:00:00 UTC')),
        );
        $this->assertSame(
            0,
            $window->openSecondsBetween(new DateTimeImmutable('2026-12-12 00:00:00 UTC'), new DateTimeImmutable('2026-12-13 23:00:00 UTC')),
        );
        $this->assertSame(
            0,
            $window->openSecondsBetween(new DateTimeImmutable('2026-12-11 12:00:00 UTC'), new DateTimeImmutable('2026-12-11 11:00:00 UTC')),
        );
    }

    public function test_open_seconds_across_a_daylight_saving_change(): void
    {
        $window = $this->warsawWorkingHours();

        $this->assertSame(
            10 * 3600 * 5,
            $window->openSecondsBetween(new DateTimeImmutable('2027-03-22 00:00:00 UTC'), new DateTimeImmutable('2027-03-27 00:00:00 UTC')),
        );
        $this->assertSame(
            10 * 3600 * 2,
            $window->openSecondsBetween(new DateTimeImmutable('2027-03-26 00:00:00 UTC'), new DateTimeImmutable('2027-03-30 00:00:00 UTC')),
        );
    }

    public function test_it_describes_itself(): void
    {
        $this->assertSame('Mon-Fri 08:00-18:00 Europe/Warsaw', $this->warsawWorkingHours()->describe());
        $this->assertSame('Mon,Wed,Fri 09:30-12:00 UTC', (new PollingWindow('UTC', [5, 1, 3], '09:30', '12:00'))->describe());
        $this->assertSame('Sat,Sun 10:00-11:00 UTC', (new PollingWindow('UTC', [6, 7], '10:00', '11:00'))->describe());
        $this->assertSame('Mon-Wed,Fri 10:00-11:00 UTC', (new PollingWindow('UTC', [1, 2, 3, 5], '10:00', '11:00'))->describe());
        $this->assertSame('Mon-Sun 00:00-23:59 UTC', (new PollingWindow('UTC', [1, 2, 3, 4, 5, 6, 7], '00:00', '23:59'))->describe());
    }

    public function test_it_formats_a_moment_in_the_window_timezone(): void
    {
        $this->assertSame(
            'Mon 2026-12-14 08:00 Europe/Warsaw',
            $this->warsawWorkingHours()->formatLocal(new DateTimeImmutable('2026-12-14 07:00:00 UTC')),
        );
    }

    public function test_it_normalises_the_weekday_order_and_round_trips_through_an_array(): void
    {
        $window = new PollingWindow('Europe/Warsaw', [5, 1, 3], '08:00', '18:00');

        $this->assertSame([1, 3, 5], $window->days);
        $this->assertEquals($window->toArray(), PollingWindow::fromArray($window->toArray())->toArray());
        $this->assertSame(['timezone' => 'Europe/Warsaw', 'days' => [1, 3, 5], 'start' => '08:00', 'end' => '18:00'], $window->toArray());
    }

    /**
     * @return array<string, array{array<array-key, mixed>}>
     */
    public static function invalidWindows(): array
    {
        $valid = ['timezone' => 'Europe/Warsaw', 'days' => [1, 2], 'start' => '08:00', 'end' => '18:00'];

        return [
            'unknown timezone' => [['timezone' => 'Mars/Olympus'] + $valid],
            'offset instead of a zone' => [['timezone' => '+02:00'] + $valid],
            'abbreviation' => [['timezone' => 'CET'] + $valid],
            'no days' => [['days' => []] + $valid],
            'weekday zero' => [['days' => [0, 1]] + $valid],
            'weekday eight' => [['days' => [1, 8]] + $valid],
            'duplicate weekday' => [['days' => [1, 1]] + $valid],
            'string weekday' => [['days' => ['1', 2]] + $valid],
            'weekdays as a map' => [['days' => ['a' => 1]] + $valid],
            'days not an array' => [['days' => 1] + $valid],
            'start after end' => [['start' => '18:00', 'end' => '08:00'] + $valid],
            'start equals end' => [['start' => '08:00', 'end' => '08:00'] + $valid],
            'overnight window' => [['start' => '22:00', 'end' => '06:00'] + $valid],
            'seconds in a time' => [['start' => '08:00:00'] + $valid],
            'single digit hour' => [['start' => '8:00'] + $valid],
            'hour 24' => [['end' => '24:00'] + $valid],
            'minute 60' => [['end' => '17:60'] + $valid],
            'missing key' => [['timezone' => 'Europe/Warsaw', 'days' => [1], 'start' => '08:00']],
            'extra key' => [$valid + ['holidays' => true]],
            'non string time' => [['start' => 800] + $valid],
        ];
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    #[DataProvider('invalidWindows')]
    public function test_it_rejects_invalid_data(array $data): void
    {
        $this->expectException(InvalidArgumentException::class);

        PollingWindow::fromArray($data);
    }
}

<?php

namespace App\Modules\Analytics\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Days in the reporting timezone. Facts are counted per day of this one
 * timezone, which every dashboard names. A day is 23 or 25 hours long when the
 * clocks change.
 */
final readonly class ReportingCalendar
{
    public function __construct(public string $timezone) {}

    public function dayOf(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone($this->timezone))->format('Y-m-d');
    }

    public function start(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable("{$date} 00:00:00", new DateTimeZone($this->timezone));
    }

    /**
     * The first instant after the day.
     */
    public function end(string $date): DateTimeImmutable
    {
        return $this->start($this->shift($date, 1));
    }

    public function shift(string $date, int $days): string
    {
        return (new DateTimeImmutable($date, new DateTimeZone('UTC')))->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    /**
     * @return list<string> every day from `$from` to `$to`, both included
     */
    public function days(string $from, string $to): array
    {
        $days = [];

        for ($day = $from; $day <= $to; $day = $this->shift($day, 1)) {
            $days[] = $day;
        }

        return $days;
    }
}

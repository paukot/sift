<?php

namespace App\Modules\Notifications\Domain;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Throwable;

/**
 * Pure time-of-day quiet window evaluated in a configured IANA timezone (docs/07, section 9).
 */
final readonly class QuietHoursWindow
{
    private DateTimeZone $zone;

    private int $startMinuteOfDay;

    private int $endMinuteOfDay;

    public function __construct(
        public string $start,
        public string $end,
        public string $timezone = 'Europe/Warsaw',
    ) {
        $this->startMinuteOfDay = self::parseClockMinutes($start);
        $this->endMinuteOfDay = self::parseClockMinutes($end);

        try {
            $this->zone = new DateTimeZone($timezone);
        } catch (Throwable $exception) {
            throw new InvalidArgumentException('Quiet hours timezone is invalid.', previous: $exception);
        }
    }

    /**
     * Whether the given instant falls inside the quiet hours window.
     * Start is inclusive; end is exclusive.
     */
    public function isQuiet(DateTimeImmutable $at): bool
    {
        if ($this->startMinuteOfDay === $this->endMinuteOfDay) {
            return false;
        }

        $local = $at->setTimezone($this->zone);
        $minute = ((int) $local->format('G')) * 60 + (int) $local->format('i');

        if ($this->startMinuteOfDay < $this->endMinuteOfDay) {
            return $minute >= $this->startMinuteOfDay && $minute < $this->endMinuteOfDay;
        }

        return $minute >= $this->startMinuteOfDay || $minute < $this->endMinuteOfDay;
    }

    /**
     * Return the earliest instant at or after $at (in UTC) that is outside quiet hours.
     */
    public function nextAllowedAt(DateTimeImmutable $at): DateTimeImmutable
    {
        $utc = new DateTimeZone('UTC');

        if (! $this->isQuiet($at)) {
            return $at->setTimezone($utc);
        }

        $local = $at->setTimezone($this->zone);
        $minute = ((int) $local->format('G')) * 60 + (int) $local->format('i');

        $targetDate = $local;
        if ($this->startMinuteOfDay > $this->endMinuteOfDay && $minute >= $this->startMinuteOfDay) {
            $targetDate = $local->modify('+1 day');
        }

        $endHour = intdiv($this->endMinuteOfDay, 60);
        $endMinute = $this->endMinuteOfDay % 60;
        $candidate = $targetDate->setTime($endHour, $endMinute, 0);

        // Guard against DST spring-forward shifting the wall-clock boundary.
        while ($this->isQuiet($candidate)) {
            $candidate = $candidate->modify('+1 minute');
        }

        return $candidate->setTimezone($utc);
    }

    private static function parseClockMinutes(string $clock): int
    {
        if (preg_match('/^(?<hour>[01]\d|2[0-3]):(?<minute>[0-5]\d)$/', $clock, $matches) !== 1) {
            throw new InvalidArgumentException('Quiet hours time must use HH:MM 24-hour format.');
        }

        return ((int) $matches['hour']) * 60 + (int) $matches['minute'];
    }
}

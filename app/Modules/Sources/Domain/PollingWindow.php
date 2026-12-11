<?php

namespace App\Modules\Sources\Domain;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/**
 * The hours in which a source may be contacted (owner requirement: no request
 * at night or outside working hours). A window is a set of ISO-8601 weekdays
 * and one local time range in one IANA timezone, for example Monday to Friday
 * 08:00-18:00 Europe/Warsaw.
 *
 * The range starts inclusive and ends exclusive, never crosses midnight, and
 * is evaluated in the window timezone, so daylight saving changes move the UTC
 * instants but never the local hours.
 */
final readonly class PollingWindow
{
    private const DAY_NAMES = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    /** The longest span openSecondsBetween() walks day by day. */
    private const MAX_SPAN_DAYS = 400;

    /** @var list<int> ISO-8601 weekdays, 1 (Monday) to 7 (Sunday), ascending. */
    public array $days;

    /**
     * @param  array<array-key, mixed>  $days  ISO-8601 weekday numbers; any order, no duplicates.
     * @param  string  $start  Local opening time, `HH:MM`, inclusive.
     * @param  string  $end  Local closing time, `HH:MM`, exclusive and later than the start.
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        public string $timezone,
        array $days,
        public string $start,
        public string $end,
    ) {
        if (! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            throw new InvalidArgumentException('The polling window timezone must be an IANA identifier such as Europe/Warsaw.');
        }

        if ($days === [] || ! array_is_list($days)) {
            throw new InvalidArgumentException('A polling window needs a non-empty list of weekdays.');
        }

        $weekdays = [];

        foreach ($days as $day) {
            if (! is_int($day) || $day < 1 || $day > 7) {
                throw new InvalidArgumentException('Polling window weekdays are ISO-8601 numbers from 1 (Monday) to 7 (Sunday).');
            }

            $weekdays[] = $day;
        }

        if (count(array_unique($weekdays)) !== count($weekdays)) {
            throw new InvalidArgumentException('Polling window weekdays must be unique.');
        }

        sort($weekdays);
        $this->days = $weekdays;

        if (self::secondsOfDay($start) >= self::secondsOfDay($end)) {
            throw new InvalidArgumentException('A polling window must start before it ends; overnight windows are not supported.');
        }
    }

    /**
     * @param  array<array-key, mixed>  $data  The shape produced by toArray().
     *
     * @throws InvalidArgumentException
     */
    public static function fromArray(array $data): self
    {
        $keys = array_keys($data);
        sort($keys);

        if ($keys !== ['days', 'end', 'start', 'timezone']) {
            throw new InvalidArgumentException('A polling window has exactly the keys timezone, days, start and end.');
        }

        $days = $data['days'];

        if (! is_array($days) || ! array_is_list($days)) {
            throw new InvalidArgumentException('Polling window days must be a list of weekday numbers.');
        }

        if (! is_string($data['timezone']) || ! is_string($data['start']) || ! is_string($data['end'])) {
            throw new InvalidArgumentException('Polling window timezone, start and end must be strings.');
        }

        return new self($data['timezone'], $days, $data['start'], $data['end']);
    }

    /**
     * Mon-Fri 08:00-18:00 Europe/Warsaw, the default for every real board.
     */
    public static function workingHours(string $timezone = 'Europe/Warsaw'): self
    {
        return new self($timezone, [1, 2, 3, 4, 5], '08:00', '18:00');
    }

    /**
     * @return array{timezone: string, days: list<int>, start: string, end: string}
     */
    public function toArray(): array
    {
        return ['timezone' => $this->timezone, 'days' => $this->days, 'start' => $this->start, 'end' => $this->end];
    }

    public function contains(DateTimeInterface $at): bool
    {
        $local = $this->localTime($at);

        if (! in_array((int) $local->format('N'), $this->days, true)) {
            return false;
        }

        $second = self::secondOfLocalDay($local);

        return $second >= self::secondsOfDay($this->start) && $second < self::secondsOfDay($this->end);
    }

    /**
     * The earliest instant at or after `$after` at which the window is open,
     * in UTC. It is `$after` itself when the window is already open.
     */
    public function nextOpening(DateTimeInterface $after): DateTimeImmutable
    {
        $utc = new DateTimeZone('UTC');

        if ($this->contains($after)) {
            return DateTimeImmutable::createFromInterface($after)->setTimezone($utc);
        }

        $local = $this->localTime($after);
        [$hour, $minute] = array_map(intval(...), explode(':', $this->start));

        for ($offset = 0; $offset <= 7; $offset++) {
            $opening = $local->modify('+'.$offset.' days')->setTime($hour, $minute);

            if ($opening > $local && in_array((int) $opening->format('N'), $this->days, true)) {
                return $opening->setTimezone($utc);
            }
        }

        throw new InvalidArgumentException('The polling window never opens.');
    }

    /**
     * Whole seconds until the window is open; zero when it is open now.
     */
    public function secondsUntilOpening(DateTimeInterface $at): int
    {
        if ($this->contains($at)) {
            return 0;
        }

        return max(1, $this->nextOpening($at)->getTimestamp() - $at->getTimestamp());
    }

    /**
     * Seconds during which the window was open between two instants. Used to
     * judge how stale a source is without counting the nights and weekends in
     * which it is not polled.
     */
    public function openSecondsBetween(DateTimeInterface $from, DateTimeInterface $to): int
    {
        $fromTimestamp = $from->getTimestamp();
        $toTimestamp = $to->getTimestamp();

        if ($toTimestamp <= $fromTimestamp) {
            return 0;
        }

        $fromTimestamp = max($fromTimestamp, $toTimestamp - self::MAX_SPAN_DAYS * 86400);

        $day = $this->localTime($to)->setTime(0, 0);
        $firstDay = $this->localTime((new DateTimeImmutable('@'.$fromTimestamp)))->setTime(0, 0);
        [$startHour, $startMinute] = array_map(intval(...), explode(':', $this->start));
        [$endHour, $endMinute] = array_map(intval(...), explode(':', $this->end));
        $seconds = 0;

        while ($day >= $firstDay) {
            if (in_array((int) $day->format('N'), $this->days, true)) {
                $opens = $day->setTime($startHour, $startMinute)->getTimestamp();
                $closes = $day->setTime($endHour, $endMinute)->getTimestamp();
                $seconds += max(0, min($closes, $toTimestamp) - max($opens, $fromTimestamp));
            }

            $day = $day->modify('-1 day');
        }

        return $seconds;
    }

    /**
     * For example `Mon-Fri 08:00-18:00 Europe/Warsaw`.
     */
    public function describe(): string
    {
        return $this->describeDays().' '.$this->start.'-'.$this->end.' '.$this->timezone;
    }

    /**
     * A moment in the window timezone, for messages: `Mon 2026-12-14 08:00 Europe/Warsaw`.
     */
    public function formatLocal(DateTimeInterface $moment): string
    {
        return $this->localTime($moment)->format('D Y-m-d H:i').' '.$this->timezone;
    }

    private function describeDays(): string
    {
        $runs = [];
        $current = [$this->days[0]];

        foreach (array_slice($this->days, 1) as $day) {
            if ($day === end($current) + 1) {
                $current[] = $day;

                continue;
            }

            $runs[] = $current;
            $current = [$day];
        }

        $runs[] = $current;

        $parts = [];

        foreach ($runs as $run) {
            if (count($run) >= 3) {
                $parts[] = self::DAY_NAMES[$run[0]].'-'.self::DAY_NAMES[end($run)];

                continue;
            }

            foreach ($run as $day) {
                $parts[] = self::DAY_NAMES[$day];
            }
        }

        return implode(',', $parts);
    }

    private function localTime(DateTimeInterface $moment): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($moment)->setTimezone(new DateTimeZone($this->timezone));
    }

    private static function secondOfLocalDay(DateTimeImmutable $local): int
    {
        return (int) $local->format('G') * 3600 + (int) $local->format('i') * 60 + (int) $local->format('s');
    }

    private static function secondsOfDay(string $time): int
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $matches) !== 1) {
            throw new InvalidArgumentException('Polling window times use the 24-hour format HH:MM.');
        }

        return (int) $matches[1] * 3600 + (int) $matches[2] * 60;
    }
}

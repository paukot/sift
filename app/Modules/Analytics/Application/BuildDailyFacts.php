<?php

namespace App\Modules\Analytics\Application;

use App\Modules\Analytics\Application\Contracts\FactStore;
use App\Modules\Analytics\Domain\ReportingCalendar;
use App\Shared\Clock\Clock;

/**
 * Builds daily facts from source history (docs/08, section 5) and says which
 * days still need it.
 */
final readonly class BuildDailyFacts
{
    /** How far back a missing day is still built without being asked for. */
    public const BACKFILL_DAYS = 400;

    public function __construct(
        private FactStore $facts,
        private ReportingCalendar $calendar,
        private Clock $clock,
    ) {}

    public function day(string $date): void
    {
        $this->facts->rebuildDay($date, $this->calendar->start($date), $this->calendar->end($date), $this->clock->now()->toDateTimeImmutable());
    }

    /**
     * Today and yesterday, which can still change, and any earlier day since
     * the first listing that has no facts of the current version.
     *
     * @return list<string> oldest first
     */
    public function dueDays(): array
    {
        $first = $this->firstDay();

        if ($first === null) {
            return [];
        }

        $today = $this->today();
        $yesterday = $this->calendar->shift($today, -1);
        $from = max($first, $this->calendar->shift($today, -self::BACKFILL_DAYS));
        $built = $this->facts->builtDays($from, $today);

        return array_values(array_filter(
            $this->calendar->days($from, $today),
            static fn (string $day): bool => ! isset($built[$day]) || $day >= $yesterday,
        ));
    }

    /**
     * The day of the earliest listing, or null with no history at all.
     */
    public function firstDay(): ?string
    {
        $earliest = $this->facts->earliestListingSeenAt();

        return $earliest === null ? null : $this->calendar->dayOf($earliest);
    }

    public function today(): string
    {
        return $this->calendar->dayOf($this->clock->now()->toDateTimeImmutable());
    }
}

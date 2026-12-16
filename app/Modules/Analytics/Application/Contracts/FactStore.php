<?php

namespace App\Modules\Analytics\Application\Contracts;

use DateTimeImmutable;

/**
 * Writes the daily facts from snapshots and lifecycle history. A day is
 * replaced as a whole, so building it again is safe.
 */
interface FactStore
{
    /**
     * @param  string  $date  Y-m-d, a day in the reporting timezone
     * @param  DateTimeImmutable  $start  first instant of the day
     * @param  DateTimeImmutable  $end  first instant after the day
     */
    public function rebuildDay(string $date, DateTimeImmutable $start, DateTimeImmutable $end, DateTimeImmutable $builtAt): void;

    /**
     * When the earliest listing was first seen, or null with no listings.
     */
    public function earliestListingSeenAt(): ?DateTimeImmutable;

    /**
     * @return array<string, DateTimeImmutable> build time by day, current version only
     */
    public function builtDays(string $from, string $to): array;
}

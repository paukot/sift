<?php

namespace App\Modules\Workflow\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The follow-up an application gets on its own: a number of days after it was
 * sent, or tomorrow when that day has already passed.
 */
final class AutomaticFollowUp
{
    public static function on(DateTimeImmutable $appliedOn, DateTimeImmutable $today, int $days): DateTimeImmutable
    {
        $due = self::day($appliedOn)->modify("+{$days} days");
        $today = self::day($today);

        return $due < $today ? $today->modify('+1 day') : $due;
    }

    /**
     * The calendar day as it reads in the date's own timezone.
     */
    private static function day(DateTimeImmutable $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment->format('Y-m-d'), new DateTimeZone('UTC'));
    }
}

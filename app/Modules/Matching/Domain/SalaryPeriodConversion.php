<?php

namespace App\Modules\Matching\Domain;

/**
 * Period-only salary conversion, version MatchingVersions::PERIOD_CONVERSION
 * (period-1): an amount per hour, day or year becomes an amount per month with
 * fixed factors (168 hours and 21 working days a month, a year of 12 months).
 * Integer minor units throughout, half-up rounding. Currencies, tax bases and
 * contracts are never converted; a period outside the four known ones is not
 * convertible.
 */
final class SalaryPeriodConversion
{
    public const HOURS_PER_MONTH = 168;

    public const DAYS_PER_MONTH = 21;

    public const MONTHS_PER_YEAR = 12;

    public static function isConvertible(string $period): bool
    {
        return in_array($period, ['hour', 'day', 'month', 'year'], true);
    }

    /**
     * The monthly equivalent of an amount in minor units, or null when the
     * period is not convertible.
     */
    public static function monthlyMinor(int $amountMinor, string $period): ?int
    {
        return match ($period) {
            'hour' => $amountMinor * self::HOURS_PER_MONTH,
            'day' => $amountMinor * self::DAYS_PER_MONTH,
            'month' => $amountMinor,
            'year' => intdiv($amountMinor * 2 + self::MONTHS_PER_YEAR, 2 * self::MONTHS_PER_YEAR),
            default => null,
        };
    }

    /**
     * The factor that turns the period into a month, as shown in evidence
     * ("168", "21", "1", "1/12"), or null when not convertible.
     */
    public static function factor(string $period): ?string
    {
        return match ($period) {
            'hour' => (string) self::HOURS_PER_MONTH,
            'day' => (string) self::DAYS_PER_MONTH,
            'month' => '1',
            'year' => '1/'.self::MONTHS_PER_YEAR,
            default => null,
        };
    }
}

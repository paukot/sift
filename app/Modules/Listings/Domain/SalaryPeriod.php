<?php

namespace App\Modules\Listings\Domain;

/**
 * The time unit an advertised amount refers to. `unknown` is stored as is and
 * never guessed into a month.
 */
enum SalaryPeriod: string
{
    case Hour = 'hour';
    case Day = 'day';
    case Month = 'month';
    case Year = 'year';
    case Unknown = 'unknown';
}

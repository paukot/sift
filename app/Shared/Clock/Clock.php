<?php

namespace App\Shared\Clock;

use Carbon\CarbonImmutable;

/**
 * Application-owned clock port (psr/clock is not a direct dependency).
 *
 * Time-sensitive logic receives this interface instead of calling now(), and
 * every value is expressed in UTC (docs/11, section 3).
 */
interface Clock
{
    public function now(): CarbonImmutable;
}

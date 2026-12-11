<?php

namespace Tests\Support;

use App\Shared\Clock\Clock;
use Carbon\CarbonImmutable;

/**
 * Test clock that stays on one instant until it is moved explicitly.
 */
final class FrozenClock implements Clock
{
    private CarbonImmutable $instant;

    public function __construct(string|CarbonImmutable $instant = '2026-12-11 12:00:00')
    {
        $this->instant = CarbonImmutable::parse($instant, 'UTC')->utc();
    }

    public function now(): CarbonImmutable
    {
        return $this->instant;
    }

    public function travelTo(string|CarbonImmutable $instant): void
    {
        $this->instant = CarbonImmutable::parse($instant, 'UTC')->utc();
    }
}

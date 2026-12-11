<?php

namespace App\Modules\Operations\Application\Data;

/**
 * How many sources are in each health state.
 */
final readonly class HealthCounts
{
    public function __construct(
        public int $total,
        public int $healthy,
        public int $degraded,
        public int $blocked,
        public int $disabled,
        public int $neverRun,
    ) {}
}

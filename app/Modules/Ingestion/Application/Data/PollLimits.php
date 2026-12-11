<?php

namespace App\Modules\Ingestion\Application\Data;

use InvalidArgumentException;

/**
 * Hard bounds of one run, independent of what an adapter declares: a runaway
 * discovery cannot fetch more than this.
 */
final readonly class PollLimits
{
    public function __construct(
        public int $maxDiscoveryPages,
        public int $maxListingsPerRun,
    ) {
        if ($maxDiscoveryPages < 1 || $maxListingsPerRun < 1) {
            throw new InvalidArgumentException('Poll limits must be positive.');
        }
    }
}

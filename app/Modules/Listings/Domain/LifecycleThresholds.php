<?php

namespace App\Modules\Listings\Domain;

use InvalidArgumentException;

/**
 * How many successive successful, complete runs must omit a listing before it
 * becomes stale and before it becomes removed (docs/04, section 4.5). Pure:
 * the numbers come from config/sift.php through LifecycleThresholdsResolver.
 */
final readonly class LifecycleThresholds
{
    public const DEFAULT_STALE_AFTER = 2;

    public const DEFAULT_REMOVED_AFTER = 4;

    public function __construct(
        public int $staleAfter = self::DEFAULT_STALE_AFTER,
        public int $removedAfter = self::DEFAULT_REMOVED_AFTER,
    ) {
        if ($staleAfter < 1) {
            throw new InvalidArgumentException('stale_after must be at least 1 run.');
        }

        if ($removedAfter <= $staleAfter) {
            throw new InvalidArgumentException('removed_after must be greater than stale_after.');
        }
    }

    /**
     * The status a listing has after it has been omitted by the given number of
     * successive runs. A removed listing stays removed, and a count below the
     * stale threshold leaves the current status alone.
     */
    public function statusAfter(LifecycleStatus $current, int $missingRunCount): LifecycleStatus
    {
        if ($current === LifecycleStatus::Removed || $missingRunCount >= $this->removedAfter) {
            return LifecycleStatus::Removed;
        }

        if ($missingRunCount >= $this->staleAfter) {
            return LifecycleStatus::Stale;
        }

        return $current;
    }
}

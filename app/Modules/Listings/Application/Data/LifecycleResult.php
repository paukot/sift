<?php

namespace App\Modules\Listings\Application\Data;

/**
 * What applying the lifecycle to one run did. `applied` is false when the run
 * was not complete: every other number is then zero and nothing was changed.
 * `missing` is the number of tracked listings omitted by the run (the value for
 * the run's missing counter).
 */
final readonly class LifecycleResult
{
    public function __construct(
        public bool $applied,
        public int $missing = 0,
        public int $markedStale = 0,
        public int $markedRemoved = 0,
        public int $reactivated = 0,
    ) {}

    public static function notApplied(): self
    {
        return new self(false);
    }
}

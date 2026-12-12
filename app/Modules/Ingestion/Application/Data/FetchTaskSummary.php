<?php

namespace App\Modules\Ingestion\Application\Data;

/**
 * Tallies of the ACTIVATED tasks of one run (backlog entries are not part of a
 * run). `open` is pending plus running; the outcome counts are of done tasks.
 */
final readonly class FetchTaskSummary
{
    public function __construct(
        public int $open = 0,
        public int $done = 0,
        public int $failed = 0,
        public int $skipped = 0,
        public int $created = 0,
        public int $changed = 0,
        public int $unchanged = 0,
        public int $unavailable = 0,
    ) {}

    public function total(): int
    {
        return $this->open + $this->done + $this->failed + $this->skipped;
    }
}

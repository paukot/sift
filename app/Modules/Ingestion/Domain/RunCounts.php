<?php

namespace App\Modules\Ingestion\Domain;

use InvalidArgumentException;

/**
 * Counters of one run. Errors are counted separately, as they are recorded.
 * Phase 1 persists no listings, so created, changed, unchanged and missing
 * stay zero until listing persistence exists.
 */
final readonly class RunCounts
{
    public function __construct(
        public int $requests = 0,
        public int $discovered = 0,
        public int $created = 0,
        public int $changed = 0,
        public int $unchanged = 0,
        public int $missing = 0,
    ) {
        foreach ([$requests, $discovered, $created, $changed, $unchanged, $missing] as $count) {
            if ($count < 0) {
                throw new InvalidArgumentException('Run counts cannot be negative.');
            }
        }
    }

    public static function none(): self
    {
        return new self;
    }

    public function withRequests(int $requests): self
    {
        return new self($requests, $this->discovered, $this->created, $this->changed, $this->unchanged, $this->missing);
    }

    public function withDiscovered(int $discovered): self
    {
        return new self($this->requests, $discovered, $this->created, $this->changed, $this->unchanged, $this->missing);
    }
}

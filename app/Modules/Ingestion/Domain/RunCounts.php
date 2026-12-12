<?php

namespace App\Modules\Ingestion\Domain;

use InvalidArgumentException;

/**
 * Counters of one run. Errors are counted separately, as they are recorded.
 * `created`, `changed` and `unchanged` are the listing observation outcomes of
 * the run (a bare discovery sighting counts as unchanged); `missing` is filled
 * when listing lifecycle runs at the end of a complete run.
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

    public function withOutcomes(int $created, int $changed, int $unchanged): self
    {
        return new self($this->requests, $this->discovered, $created, $changed, $unchanged, $this->missing);
    }

    public function withMissing(int $missing): self
    {
        return new self($this->requests, $this->discovered, $this->created, $this->changed, $this->unchanged, $missing);
    }

    /**
     * Add the outcomes of detail fetches to the discovery outcomes.
     */
    public function plusOutcomes(int $created, int $changed, int $unchanged): self
    {
        return new self($this->requests, $this->discovered, $this->created + $created, $this->changed + $changed, $this->unchanged + $unchanged, $this->missing);
    }
}

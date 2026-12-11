<?php

namespace App\Modules\Sources\Application\Data;

/**
 * Opaque, durable position of a discovery run. Discovery never assumes list
 * order means publication time.
 */
final readonly class DiscoveryCursor
{
    public function __construct(
        public ?string $position = null,
        public int $pagesFetched = 0,
    ) {}

    public static function initial(): self
    {
        return new self;
    }

    public function isInitial(): bool
    {
        return $this->position === null && $this->pagesFetched === 0;
    }

    public function advancedTo(?string $position): self
    {
        return new self($position, $this->pagesFetched + 1);
    }
}

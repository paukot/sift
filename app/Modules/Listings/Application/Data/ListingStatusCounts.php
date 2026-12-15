<?php

namespace App\Modules\Listings\Application\Data;

/**
 * Counts of tracked listings for a source or globally, broken down by lifecycle status.
 */
final readonly class ListingStatusCounts
{
    public function __construct(
        public int $total,
        public int $active,
        public int $stale,
        public int $removed,
    ) {}

    public static function empty(): self
    {
        return new self(total: 0, active: 0, stale: 0, removed: 0);
    }
}

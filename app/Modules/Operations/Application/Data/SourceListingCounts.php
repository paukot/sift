<?php

namespace App\Modules\Operations\Application\Data;

use App\Modules\Listings\Application\Data\ListingStatusCounts;

/**
 * Operations-owned view of tracked listing counts so Operations Presentation
 * never depends directly on the Listings module.
 */
final readonly class SourceListingCounts
{
    public function __construct(
        public int $total,
        public int $active,
        public int $stale,
        public int $removed,
    ) {}

    public static function fromListings(ListingStatusCounts $counts): self
    {
        return new self(
            total: $counts->total,
            active: $counts->active,
            stale: $counts->stale,
            removed: $counts->removed,
        );
    }

    public static function empty(): self
    {
        return new self(total: 0, active: 0, stale: 0, removed: 0);
    }
}

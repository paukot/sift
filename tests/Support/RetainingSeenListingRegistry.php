<?php

namespace Tests\Support;

use App\Modules\Ingestion\Application\Contracts\SeenListingRegistry;

/**
 * Seen-listing registry that keeps its rows when a run is finalised, so a test
 * can inspect what discovery remembered after the whole run has ended.
 */
final readonly class RetainingSeenListingRegistry implements SeenListingRegistry
{
    public function __construct(private SeenListingRegistry $inner) {}

    public function remember(string $runId, array $externalIds): void
    {
        $this->inner->remember($runId, $externalIds);
    }

    public function externalIds(string $runId): iterable
    {
        return $this->inner->externalIds($runId);
    }

    public function count(string $runId): int
    {
        return $this->inner->count($runId);
    }

    public function clear(string $runId): void {}
}

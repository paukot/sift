<?php

namespace App\Modules\Deduplication\Application;

use App\Modules\Deduplication\Application\Contracts\ClusterAutoMerger;
use App\Modules\Deduplication\Domain\MergeOrigin;

/**
 * Placeholder auto-merger used before cluster merge orchestration is wired.
 */
final class NoOpClusterAutoMerger implements ClusterAutoMerger
{
    public function mergeListings(
        string $firstListingId,
        string $secondListingId,
        MergeOrigin $origin,
        string $reason,
        ?int $score = null,
        array $evidence = [],
        ?string $candidateId = null,
    ): bool {
        return false;
    }
}

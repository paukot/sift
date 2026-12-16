<?php

namespace App\Modules\Deduplication\Application\Contracts;

use App\Modules\Deduplication\Domain\MergeOrigin;

/**
 * Merges the clusters of two listings when deduplication decides they represent
 * the same vacancy.
 */
interface ClusterAutoMerger
{
    /**
     * @param  array<string, mixed>  $evidence
     * @return bool true when a merge actually happened, false when already in the same cluster or skipped
     */
    public function mergeListings(
        string $firstListingId,
        string $secondListingId,
        MergeOrigin $origin,
        string $reason,
        ?int $score = null,
        array $evidence = [],
        ?string $candidateId = null,
    ): bool;
}

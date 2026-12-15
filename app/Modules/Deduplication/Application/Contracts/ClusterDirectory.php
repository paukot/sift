<?php

namespace App\Modules\Deduplication\Application\Contracts;

/**
 * Read-only lookup other modules use to find the vacancy a listing belongs to.
 */
interface ClusterDirectory
{
    /**
     * The id of the cluster the listing currently belongs to, or null when it
     * has not been assigned yet.
     */
    public function clusterIdOfListing(string $listingId): ?string;
}

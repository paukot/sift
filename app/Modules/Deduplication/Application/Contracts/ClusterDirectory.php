<?php

namespace App\Modules\Deduplication\Application\Contracts;

/**
 * Read-only lookup other modules use to find the vacancy a listing belongs to
 * and its merge lineage.
 */
interface ClusterDirectory
{
    /**
     * The id of the cluster the listing currently belongs to, or null when it
     * has not been assigned yet.
     */
    public function clusterIdOfListing(string $listingId): ?string;

    /**
     * Returns `$clusterId` and every cluster transitively absorbed into it via
     * `merged_into_cluster_id`, in deterministic order.
     *
     * @return list<string>
     */
    public function lineageClusterIds(string $clusterId): array;
}

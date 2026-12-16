<?php

namespace App\Modules\Deduplication\Application\Contracts;

use App\Modules\Deduplication\Application\Data\ClusterAssignment;
use App\Modules\Deduplication\Application\Data\ClusterSummary;
use App\Modules\Deduplication\Application\Data\NewCluster;
use App\Modules\Deduplication\Domain\ClusterStatus;
use DateTimeImmutable;

/**
 * Persistence of clusters and their memberships. Memberships are never
 * deleted: leaving a cluster sets `removed_at` (not needed before similarity
 * matching exists, so there is no such method yet).
 */
interface ClusterRepository extends ClusterDirectory
{
    /**
     * Gives the listing a cluster of its own unless it already has a current
     * membership. Serialised per listing, so two concurrent calls create one
     * cluster, not two.
     */
    public function createForListing(NewCluster $cluster): ClusterAssignment;

    public function find(string $clusterId): ?ClusterSummary;

    /**
     * Reads the cluster and takes a row lock until the surrounding transaction
     * ends.
     */
    public function lock(string $clusterId): ?ClusterSummary;

    /**
     * @return list<string> listing ids of the current members, in id order
     */
    public function memberListingIds(string $clusterId): array;

    public function update(string $clusterId, string $representativeListingId, ClusterStatus $status, DateTimeImmutable $lastActiveAt, DateTimeImmutable $at): void;

    /**
     * Every cluster id, in id order, in chunks of at most `$size`, read lazily.
     *
     * @return iterable<list<string>>
     */
    public function clusterIdChunks(int $size): iterable;

    /**
     * Listings that have no current membership, in id order, in chunks of at
     * most `$size`, read lazily.
     *
     * @return iterable<list<string>>
     */
    public function unclusteredListingIdChunks(int $size): iterable;

    /**
     * @return array{total: int, active: int, merged: int, multi_member: int}
     */
    public function clusterCounts(): array;
}

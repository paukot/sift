<?php

namespace App\Modules\Deduplication\Application\Contracts;

use App\Modules\Deduplication\Application\Data\ClusterAssignment;
use App\Modules\Deduplication\Application\Data\ClusterMemberSummary;
use App\Modules\Deduplication\Application\Data\ClusterSummary;
use App\Modules\Deduplication\Application\Data\NewCluster;
use App\Modules\Deduplication\Domain\ClusterStatus;
use App\Modules\Deduplication\Domain\DecisionType;
use DateTimeImmutable;

/**
 * Persistence of clusters and their memberships. Memberships are never
 * deleted: leaving a cluster sets `removed_at`, keeping the full history of
 * merges and splits.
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
     * Locks multiple clusters in ascending id order to avoid deadlocks.
     *
     * @param  list<string>  $clusterIds
     * @return array<string, ClusterSummary>
     */
    public function lockMany(array $clusterIds): array;

    /**
     * @return list<string> listing ids of the current members, in id order
     */
    public function memberListingIds(string $clusterId): array;

    /**
     * @return list<ClusterMemberSummary>
     */
    public function currentMembers(string $clusterId): array;

    public function wasListingInCluster(string $listingId, string $clusterId): bool;

    public function update(string $clusterId, string $representativeListingId, ClusterStatus $status, DateTimeImmutable $lastActiveAt, DateTimeImmutable $at): void;

    public function updateMergedState(
        string $clusterId,
        string $representativeListingId,
        ClusterStatus $status,
        DateTimeImmutable $firstSeenAt,
        DateTimeImmutable $lastActiveAt,
        DateTimeImmutable $at,
    ): void;

    /**
     * Moves all current memberships from `$fromClusterId` to `$toClusterId`
     * inside the surrounding transaction (`removed_at` set on old rows first to
     * satisfy the one-current-membership-per-listing partial unique index).
     *
     * @param  array<string, mixed>  $evidence
     * @return list<string> moved listing ids
     */
    public function moveMembers(
        string $fromClusterId,
        string $toClusterId,
        DecisionType $decisionType,
        string $ruleVersion,
        ?int $similarityScore,
        array $evidence,
        DateTimeImmutable $at,
    ): array;

    /**
     * Splits a single listing out of `$fromClusterId` into `$newCluster` inside
     * the surrounding transaction.
     */
    public function moveListingToNewCluster(string $listingId, string $fromClusterId, NewCluster $newCluster): void;

    public function closeAsMerged(string $absorbedClusterId, string $survivorClusterId, DateTimeImmutable $at): void;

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
     * @param  list<string>  $listingIds
     * @return array<string, string> cluster id keyed by listing id for current memberships
     */
    public function clusterIdsOfListings(array $listingIds): array;

    /**
     * @param  list<string>  $clusterIds
     * @return array<string, string> representative listing id by cluster id
     */
    public function representativeListingIds(array $clusterIds): array;

    /**
     * @param  list<string>  $clusterIds
     * @return array<string, list<string>> current member listing ids by cluster id, in id order
     */
    public function memberListingIdsByCluster(array $clusterIds): array;

    /**
     * @return array{total: int, active: int, merged: int, multi_member: int}
     */
    public function clusterCounts(): array;
}

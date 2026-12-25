<?php

namespace App\Modules\Matching\Application\Contracts;

use App\Modules\Matching\Application\Data\NewFeedItem;
use DateTimeImmutable;

/**
 * Writes the cluster_feed_items projection.
 */
interface FeedProjectionRepository
{
    /**
     * Inserts the rows or updates the existing row of the same user and
     * cluster. The workflow status of an existing row is left as it is.
     *
     * @param  list<NewFeedItem>  $items
     */
    public function upsert(array $items): void;

    /**
     * Deletes the cluster's rows except those of the given users.
     *
     * @param  list<string>  $keepUserIds
     * @return int the number of rows deleted
     */
    public function deleteForClusterExcept(string $clusterId, array $keepUserIds): int;

    /**
     * Ids of the clusters that have an evaluation or a feed row of the preset
     * (any version), in id order.
     *
     * @return list<string>
     */
    public function clusterIdsOfPreset(string $presetId): array;

    /**
     * Ids of the open clusters whose row says they had expired by the given
     * moment, in id order.
     *
     * @return list<string>
     */
    public function clusterIdsExpiredBy(DateTimeImmutable $moment): array;
}

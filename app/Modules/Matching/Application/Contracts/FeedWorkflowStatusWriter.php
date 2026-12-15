<?php

namespace App\Modules\Matching\Application\Contracts;

/**
 * The one write the workflow makes into the feed projection: the status of a
 * row, so the feed can filter on it without a join. A projection rebuild never
 * changes this column; only the workflow does.
 */
interface FeedWorkflowStatusWriter
{
    /**
     * Sets the status on the user's row of the cluster. No row (the cluster is
     * not in the user's feed) is not an error: the projection picks the status
     * up when it creates the row.
     */
    public function setStatus(string $userId, string $clusterId, string $status): void;
}

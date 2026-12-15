<?php

namespace App\Modules\Workflow\Application\Contracts;

/**
 * Read-only lookup the feed projection uses to give a new feed row the status
 * the user has already set on the vacancy.
 */
interface JobStatusReader
{
    /**
     * @return array<string, string> the stored status by user id; a user with no stored state is absent
     */
    public function statusesOfCluster(string $clusterId): array;
}

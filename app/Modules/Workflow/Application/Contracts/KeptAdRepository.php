<?php

namespace App\Modules\Workflow\Application\Contracts;

use App\Modules\Workflow\Application\Data\KeptAd;

/**
 * Persistence of the users' own copies of ads, one per user and vacancy.
 */
interface KeptAdRepository
{
    public function find(string $userId, string $clusterId): ?KeptAd;

    /**
     * @return list<KeptAd> oldest first
     */
    public function allOfUser(string $userId): array;

    /**
     * Stores the copy, in place of an earlier one of the same vacancy.
     */
    public function put(KeptAd $ad): void;

    /**
     * Moves a copy to the vacancy its own was merged into, unless there is one already.
     */
    public function moveCluster(string $userId, string $fromClusterId, string $toClusterId): void;

    /**
     * Applications to vacancies of Sift, of every user, that have no copy.
     *
     * @return list<array{userId: string, clusterId: string, listingId: string|null}>
     */
    public function applicationsWithout(): array;
}

<?php

namespace App\Modules\Matching\Application\Contracts;

use App\Modules\Matching\Domain\FeedVisit;

/**
 * The stored feed visit times of a user.
 */
interface FeedVisits
{
    public function find(string $userId): FeedVisit;

    /**
     * The stored visit times, holding the row until the surrounding transaction ends.
     */
    public function lock(string $userId): FeedVisit;

    public function save(string $userId, FeedVisit $visit): void;
}

<?php

namespace App\Modules\Matching\Application\Contracts;

use App\Modules\Matching\Application\Data\FeedCriteria;
use App\Modules\Matching\Application\Data\FeedItem;
use App\Modules\Matching\Domain\FeedCursor;

/**
 * Reads the personal feed in its stable order.
 */
interface FeedReader
{
    /**
     * Up to `$limit` items of the user's feed that match the criteria, in feed
     * order, strictly after the cursor when one is given.
     *
     * @return list<FeedItem>
     */
    public function after(string $userId, FeedCriteria $criteria, ?FeedCursor $cursor, int $limit): array;

    /**
     * How many open clusters of the user's feed each preset currently
     * represents, by preset id. A preset without a match is left out.
     *
     * @return array<string, int>
     */
    public function matchCountsByPreset(string $userId): array;
}

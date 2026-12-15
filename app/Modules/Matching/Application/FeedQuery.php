<?php

namespace App\Modules\Matching\Application;

use App\Modules\Matching\Application\Contracts\FeedReader;
use App\Modules\Matching\Application\Data\FeedCriteria;
use App\Modules\Matching\Application\Data\FeedPage;
use App\Modules\Matching\Domain\FeedCursor;
use App\Modules\Matching\Domain\InvalidFeedCursor;

/**
 * The personal feed, one page at a time, with cursor pagination (docs/11,
 * section 5). The order is the stable comparator of docs/06: score, then
 * publication time, then first-seen time, then cluster id, so a page never
 * repeats or skips an item while the feed changes underneath it.
 */
final readonly class FeedQuery
{
    public const DEFAULT_LIMIT = 25;

    public const MAX_LIMIT = 100;

    public function __construct(private FeedReader $feed) {}

    /**
     * @throws InvalidFeedCursor when the cursor is not one this query issued
     */
    public function __invoke(string $userId, FeedCriteria $criteria = new FeedCriteria, ?string $cursor = null, int $limit = self::DEFAULT_LIMIT): FeedPage
    {
        $limit = max(1, min($limit, self::MAX_LIMIT));
        $position = $cursor === null || $cursor === '' ? null : FeedCursor::decode($cursor);

        $items = $this->feed->after($userId, $criteria, $position, $limit + 1);
        $hasMore = count($items) > $limit;
        $items = array_slice($items, 0, $limit);

        return new FeedPage(
            $items,
            $hasMore && $items !== [] ? $items[array_key_last($items)]->cursor()->encode() : null,
        );
    }
}

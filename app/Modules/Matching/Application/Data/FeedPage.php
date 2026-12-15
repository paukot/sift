<?php

namespace App\Modules\Matching\Application\Data;

/**
 * One page of the feed. `nextCursor` is null on the last page.
 */
final readonly class FeedPage
{
    /**
     * @param  list<FeedItem>  $items
     */
    public function __construct(
        public array $items,
        public ?string $nextCursor,
    ) {}
}

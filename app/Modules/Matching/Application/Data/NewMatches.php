<?php

namespace App\Modules\Matching\Application\Data;

/**
 * What the feed would mark as new if it were opened now.
 */
final readonly class NewMatches
{
    /**
     * @param  bool  $hasVisited  false until the feed has been opened once, when nothing can be new
     * @param  list<FeedItem>  $best  the highest scoring of them
     */
    public function __construct(
        public bool $hasVisited,
        public int $count,
        public array $best,
    ) {}
}

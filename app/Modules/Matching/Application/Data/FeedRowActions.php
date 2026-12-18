<?php

namespace App\Modules\Matching\Application\Data;

/**
 * What the user can do with one feed row without opening it.
 */
final readonly class FeedRowActions
{
    /**
     * @param  list<string>  $moves  the statuses the vacancy can be moved to from the feed
     * @param  list<FeedBoard>  $boards
     * @param  string|null  $url  the representative listing on its board, while it is still listed
     * @param  string|null  $appliedOn  the day the user applied, as Y-m-d
     * @param  string|null  $appliedVia  the board they applied through, when recorded and still a member
     * @param  bool  $isApplied  whether the user has applied: the vacancy is in an application stage, or an application date is recorded
     */
    public function __construct(
        public array $moves,
        public array $boards,
        public ?string $url,
        public ?string $boardName,
        public ?string $appliedOn = null,
        public ?string $appliedVia = null,
        public bool $isApplied = false,
    ) {}
}

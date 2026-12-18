<?php

namespace App\Modules\Matching\Application\Data;

/**
 * How the feed is ordered. Both orders end in the same ties (first seen, then
 * cluster id), so a page never repeats or skips an item under either one.
 */
enum FeedSort: string
{
    case Score = 'score';
    case Newest = 'newest';

    public function label(): string
    {
        return match ($this) {
            self::Score => 'Best match',
            self::Newest => 'Newest',
        };
    }
}

<?php

namespace App\Modules\Listings\Domain;

/**
 * Where a listing stands on its source (docs/04, section 4.5). Active listings
 * are seen regularly; stale ones were omitted by enough successive complete
 * runs to be doubtful; removed ones were omitted for longer. Only a complete,
 * successful run can move a listing towards removed; any sighting moves it
 * back to active.
 */
enum LifecycleStatus: string
{
    case Active = 'active';
    case Stale = 'stale';
    case Removed = 'removed';

    public function isLive(): bool
    {
        return $this !== self::Removed;
    }
}

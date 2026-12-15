<?php

namespace App\Modules\Deduplication\Domain;

/**
 * A vacancy cluster is active while any member listing is live (active or
 * stale, not removed) and closed once every member is removed (docs/06, s8).
 */
enum ClusterStatus: string
{
    case Active = 'active';
    case Closed = 'closed';

    public static function forMembers(bool $anyMemberLive): self
    {
        return $anyMemberLive ? self::Active : self::Closed;
    }
}

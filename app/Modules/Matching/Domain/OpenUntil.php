<?php

namespace App\Modules\Matching\Domain;

use DateTimeImmutable;

/**
 * Until when a vacancy can still be applied to, from the listings that are
 * live: the latest of their expiry dates. It is unknown as soon as one of them
 * states no expiry, or was seen on its board after expiring, because boards
 * extend listings without changing the date.
 */
final class OpenUntil
{
    /**
     * @param  list<array{expiresAt: ?DateTimeImmutable, lastSeenAt: DateTimeImmutable}>  $liveListings
     */
    public static function of(array $liveListings): ?DateTimeImmutable
    {
        $latest = null;

        foreach ($liveListings as $listing) {
            if ($listing['expiresAt'] === null || $listing['lastSeenAt'] > $listing['expiresAt']) {
                return null;
            }

            if ($latest === null || $listing['expiresAt'] > $latest) {
                $latest = $listing['expiresAt'];
            }
        }

        return $latest;
    }
}

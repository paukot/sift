<?php

namespace App\Modules\Listings\Domain;

use RuntimeException;

/**
 * A record claims an identity that collides with another listing: the same
 * canonical URL under a different external id on one source. The record is
 * rejected rather than merged, because merging two ids silently would corrupt
 * the history of both.
 */
final class ListingIdentityConflict extends RuntimeException
{
    public static function canonicalUrlTaken(string $sourceId, string $externalId, string $canonicalUrl): self
    {
        return new self(sprintf(
            'Listing %s on source %s cannot be recorded: the canonical url %s belongs to another listing.',
            $externalId,
            $sourceId,
            $canonicalUrl,
        ));
    }
}

<?php

namespace App\Modules\Listings\Application\Data;

/**
 * A listing row locked for the rest of the transaction, and whether this call
 * created it.
 */
final readonly class LockedListing
{
    public function __construct(
        public TrackedListing $listing,
        public bool $created,
    ) {}
}

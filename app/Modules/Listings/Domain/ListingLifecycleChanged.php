<?php

namespace App\Modules\Listings\Domain;

/**
 * Dispatched after commit when a listing moves between active, stale and
 * removed. `ingestionRunId` is the run whose evidence caused the move.
 */
final readonly class ListingLifecycleChanged
{
    public function __construct(
        public string $listingId,
        public string $sourceId,
        public LifecycleStatus $from,
        public LifecycleStatus $to,
        public string $reasonCode,
        public ?string $ingestionRunId,
    ) {}
}

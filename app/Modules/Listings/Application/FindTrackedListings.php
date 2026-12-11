<?php

namespace App\Modules\Listings\Application;

use App\Modules\Listings\Application\Contracts\ListingRepository;
use App\Modules\Listings\Application\Data\TrackedListing;

/**
 * Tells Ingestion which of the listings a discovery page referenced it already
 * tracks, with their lifecycle status and the time of the last detail fetch,
 * so it can decide which references need a fetch. Read-only; any number of
 * ids is fine (the lookup is chunked).
 */
final readonly class FindTrackedListings
{
    public function __construct(private ListingRepository $listings) {}

    /**
     * @param  list<string>  $externalIds
     * @return array<string, TrackedListing> keyed by external id; untracked ids are absent
     */
    public function __invoke(string $sourceId, array $externalIds): array
    {
        if ($externalIds === []) {
            return [];
        }

        return $this->listings->findTracked($sourceId, $externalIds);
    }
}

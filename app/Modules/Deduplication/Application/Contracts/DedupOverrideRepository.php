<?php

namespace App\Modules\Deduplication\Application\Contracts;

use App\Modules\Deduplication\Application\Data\DedupOverride;
use App\Modules\Deduplication\Application\Data\NewDedupOverride;
use App\Modules\Deduplication\Domain\ListingPair;

interface DedupOverrideRepository
{
    public function activeForPair(ListingPair $pair, ?string $userId = null): ?DedupOverride;

    /**
     * @return list<DedupOverride>
     */
    public function activeForListing(string $listingId, ?string $userId = null): array;

    /**
     * Records an active override for `(user_id, pair)`, superseding any prior
     * active override so the audit trail stays intact.
     */
    public function record(NewDedupOverride $override): DedupOverride;

    public function activeCount(): int;
}

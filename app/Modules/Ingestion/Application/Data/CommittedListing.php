<?php

namespace App\Modules\Ingestion\Application\Data;

use App\Modules\Listings\Domain\ObservationOutcome;

/**
 * What committing one candidate did to the canonical listing history.
 * `replayed` means the same listing had already been recorded for this run
 * and kind, nothing was written and it must not be counted again.
 */
final readonly class CommittedListing
{
    public function __construct(
        public string $listingId,
        public ObservationOutcome $outcome,
        public bool $snapshotCreated,
        public bool $reactivated,
        public bool $replayed,
    ) {}
}

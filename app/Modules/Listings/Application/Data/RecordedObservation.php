<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\ObservationOutcome;

/**
 * What recording an observation did. `snapshotCreated` is true for created and
 * changed outcomes, `reactivated` is true whenever a stale or removed listing
 * became active again (also together with a changed outcome), and `replayed`
 * is true when the same run and kind had already been recorded, in which case
 * nothing was written and the caller must not count it again.
 */
final readonly class RecordedObservation
{
    public function __construct(
        public ObservationOutcome $outcome,
        public string $listingId,
        public ?string $snapshotId,
        public string $observationId,
        public bool $snapshotCreated = false,
        public bool $reactivated = false,
        public bool $replayed = false,
    ) {}
}

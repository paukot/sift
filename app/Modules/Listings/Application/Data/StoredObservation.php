<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\ObservationResult;

/**
 * An observation that already exists, as far as a replay check needs it.
 */
final readonly class StoredObservation
{
    public function __construct(
        public string $id,
        public ObservationResult $result,
        public ?string $snapshotId,
    ) {}
}

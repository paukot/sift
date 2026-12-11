<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Listings\Domain\ObservationResult;
use DateTimeImmutable;

/**
 * An observation row to insert. (listingId, runId, kind) is unique.
 */
final readonly class NewObservation
{
    public function __construct(
        public string $listingId,
        public string $runId,
        public ObservationKind $kind,
        public DateTimeImmutable $observedAt,
        public ObservationResult $result,
        public ?string $contentHash = null,
        public ?string $snapshotId = null,
        public ?int $httpStatus = null,
        public ?string $availabilitySignal = null,
    ) {}
}

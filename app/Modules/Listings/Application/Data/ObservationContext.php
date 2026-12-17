<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\ObservationKind;
use DateTimeImmutable;

/**
 * The circumstances of one observation: the run that made it, whether it was a
 * discovery sighting or a detail fetch, when (UTC) and what the HTTP exchange
 * said. Run id plus kind is the idempotency key of the observation.
 * `listFingerprint` is the digest of the list-page data a detail fetch was
 * made for; it is stored with the listing so a later change can be noticed.
 */
final readonly class ObservationContext
{
    public function __construct(
        public string $runId,
        public ObservationKind $kind,
        public DateTimeImmutable $observedAt,
        public ?int $httpStatus = null,
        public ?string $availabilitySignal = null,
        public ?string $listFingerprint = null,
    ) {}
}

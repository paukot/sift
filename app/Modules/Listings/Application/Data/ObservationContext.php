<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\ObservationKind;
use DateTimeImmutable;

/**
 * The circumstances of one observation: the run that made it, whether it was a
 * discovery sighting or a detail fetch, when (UTC) and what the HTTP exchange
 * said. Run id plus kind is the idempotency key of the observation.
 */
final readonly class ObservationContext
{
    public function __construct(
        public string $runId,
        public ObservationKind $kind,
        public DateTimeImmutable $observedAt,
        public ?int $httpStatus = null,
        public ?string $availabilitySignal = null,
    ) {}
}

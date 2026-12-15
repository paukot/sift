<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Listings\Domain\ObservationResult;
use DateTimeImmutable;

final readonly class ObservationDetail
{
    public function __construct(
        public string $id,
        public string $runId,
        public ObservationKind $kind,
        public ObservationResult $result,
        public ?int $httpStatus,
        public ?string $availabilitySignal,
        public ?string $snapshotId,
        public ?string $shortContentHash,
        public DateTimeImmutable $observedAt,
    ) {}
}

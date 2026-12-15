<?php

namespace App\Modules\Operations\Application\Data;

use DateTimeImmutable;

final readonly class ObservationView
{
    public function __construct(
        public string $id,
        public string $runId,
        public string $kind,
        public string $result,
        public ?int $httpStatus,
        public ?string $availabilitySignal,
        public ?string $snapshotId,
        public ?string $shortContentHash,
        public DateTimeImmutable $observedAt,
    ) {}
}

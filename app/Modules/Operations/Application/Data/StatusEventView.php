<?php

namespace App\Modules\Operations\Application\Data;

use DateTimeImmutable;

final readonly class StatusEventView
{
    public function __construct(
        public string $id,
        public ?string $fromStatus,
        public string $toStatus,
        public string $reasonCode,
        public ?string $runId,
        public DateTimeImmutable $occurredAt,
    ) {}
}

<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\LifecycleStatus;
use DateTimeImmutable;

final readonly class StatusEventDetail
{
    public function __construct(
        public string $id,
        public ?LifecycleStatus $fromStatus,
        public LifecycleStatus $toStatus,
        public string $reasonCode,
        public ?string $runId,
        public DateTimeImmutable $occurredAt,
    ) {}
}

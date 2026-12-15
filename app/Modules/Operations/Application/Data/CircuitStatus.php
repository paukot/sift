<?php

namespace App\Modules\Operations\Application\Data;

use DateTimeImmutable;

final readonly class CircuitStatus
{
    public function __construct(
        /** One of closed, open, half_open. */
        public string $state,
        public ?string $reason,
        public ?DateTimeImmutable $openedAt,
        public ?DateTimeImmutable $cooldownEndsAt,
        public bool $manualResetRequired,
        public bool $resetAllowed,
    ) {}
}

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
        /** Failures in a row in the current incident, zero while closed. */
        public int $failureStreak,
        public bool $resetAllowed,
    ) {}
}

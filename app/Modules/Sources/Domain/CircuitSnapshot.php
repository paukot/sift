<?php

namespace App\Modules\Sources\Domain;

use DateTimeImmutable;

final readonly class CircuitSnapshot
{
    public function __construct(
        public CircuitState $state,
        public ?DateTimeImmutable $openedAt = null,
        public ?string $reason = null,
        public ?int $cooldownSeconds = null,
        public int $consecutiveFailedRuns = 0,
        public int $consecutiveParseFailureRuns = 0,
        public int $consecutiveEmptyRuns = 0,
        public bool $hasDiscoveredListings = false,
    ) {}

    public static function closed(bool $hasDiscoveredListings = false): self
    {
        return new self(
            state: CircuitState::Closed,
            hasDiscoveredListings: $hasDiscoveredListings,
        );
    }

    public function effectiveStateAt(DateTimeImmutable $now): CircuitState
    {
        if ($this->state !== CircuitState::Open) {
            return $this->state;
        }

        $endsAt = $this->cooldownEndsAt();

        if ($endsAt !== null && $now >= $endsAt) {
            return CircuitState::HalfOpen;
        }

        return CircuitState::Open;
    }

    public function isOpenAt(DateTimeImmutable $now): bool
    {
        return $this->effectiveStateAt($now) === CircuitState::Open;
    }

    public function requiresManualReset(): bool
    {
        return $this->state === CircuitState::Open && $this->cooldownSeconds === null;
    }

    public function cooldownEndsAt(): ?DateTimeImmutable
    {
        if ($this->openedAt === null || $this->cooldownSeconds === null) {
            return null;
        }

        return $this->openedAt->modify('+'.$this->cooldownSeconds.' seconds');
    }

    public function remainingCooldownSeconds(DateTimeImmutable $now): ?int
    {
        $endsAt = $this->cooldownEndsAt();

        if ($endsAt === null || $now >= $endsAt) {
            return null;
        }

        return max(1, $endsAt->getTimestamp() - $now->getTimestamp());
    }
}

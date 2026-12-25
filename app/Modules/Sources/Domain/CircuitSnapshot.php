<?php

namespace App\Modules\Sources\Domain;

use DateTimeImmutable;

final readonly class CircuitSnapshot
{
    /**
     * Pause of an open breaker stored without a cooldown. Such rows were
     * written when an access block still waited for a manual reset; they now
     * end by themselves like every other pause.
     */
    public const LEGACY_COOLDOWN_SECONDS = 3600;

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

    /**
     * How many failures followed each other in the current incident, of any
     * kind. It only grows while the breaker keeps re-opening and is zero again
     * once it closes.
     */
    public function failureStreak(): int
    {
        return $this->consecutiveFailedRuns + $this->consecutiveParseFailureRuns + $this->consecutiveEmptyRuns;
    }

    public function cooldownEndsAt(): ?DateTimeImmutable
    {
        if ($this->state !== CircuitState::Open || $this->openedAt === null) {
            return null;
        }

        return $this->openedAt->modify('+'.($this->cooldownSeconds ?? self::LEGACY_COOLDOWN_SECONDS).' seconds');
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

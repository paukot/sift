<?php

namespace App\Modules\Sources\Domain;

use DateTimeImmutable;

/**
 * Pure per-source circuit breaker state machine (docs/09, section 5; docs/02,
 * section 8).
 *
 * - AccessBlocked opens the breaker immediately with no automatic cooldown
 *   (admin reset required).
 * - Repeated parse/invalid runs above threshold, consecutive failed runs, or
 *   repeated empty discoveries for a source that previously returned listings
 *   open the breaker with an initial cooldown.
 * - After the cooldown elapses, the effective state becomes half-open for one
 *   probe run: success closes the breaker; failure re-opens with doubled
 *   cooldown capped at `maxCooldownSeconds`.
 */
final readonly class CircuitBreaker
{
    public const REASON_ACCESS_BLOCKED = 'access_blocked';

    public const REASON_PARSE_FAILURES = 'consecutive_parse_failures';

    public const REASON_FAILED_RUNS = 'consecutive_failed_runs';

    public const REASON_EMPTY_DISCOVERY = 'repeated_empty_discovery';

    public function __construct(private CircuitBreakerConfig $config) {}

    public function onRunOutcome(CircuitSnapshot $current, RunOutcomeSignal $signal, DateTimeImmutable $now): CircuitSnapshot
    {
        if ($signal->cancelled) {
            return $current;
        }

        $hasDiscovered = $current->hasDiscoveredListings || $signal->discoveredCount > 0;

        if ($signal->accessBlocked) {
            return new CircuitSnapshot(
                state: CircuitState::Open,
                openedAt: $now,
                reason: self::REASON_ACCESS_BLOCKED,
                cooldownSeconds: null,
                consecutiveFailedRuns: $current->consecutiveFailedRuns + 1,
                consecutiveParseFailureRuns: $current->consecutiveParseFailureRuns,
                consecutiveEmptyRuns: $current->consecutiveEmptyRuns,
                hasDiscoveredListings: $hasDiscovered,
            );
        }

        $isParseFailureRun = $this->isParseFailureRun($signal);
        $isEmptyAfterHistory = $current->hasDiscoveredListings && $signal->discoveredCount === 0 && ! $signal->failed;

        if ($current->effectiveStateAt($now) === CircuitState::HalfOpen) {
            if ($signal->succeeded && ! $isParseFailureRun && ! $isEmptyAfterHistory) {
                return CircuitSnapshot::closed($hasDiscovered);
            }

            $baseCooldown = $current->cooldownSeconds ?? $this->config->initialCooldownSeconds;
            $nextCooldown = min($this->config->maxCooldownSeconds, max($this->config->initialCooldownSeconds, $baseCooldown * 2));
            $reason = match (true) {
                $isParseFailureRun => self::REASON_PARSE_FAILURES,
                $isEmptyAfterHistory => self::REASON_EMPTY_DISCOVERY,
                default => $current->reason ?? self::REASON_FAILED_RUNS,
            };

            return new CircuitSnapshot(
                state: CircuitState::Open,
                openedAt: $now,
                reason: $reason,
                cooldownSeconds: $nextCooldown,
                consecutiveFailedRuns: $signal->failed ? $current->consecutiveFailedRuns + 1 : 0,
                consecutiveParseFailureRuns: $isParseFailureRun ? $current->consecutiveParseFailureRuns + 1 : 0,
                consecutiveEmptyRuns: $isEmptyAfterHistory ? $current->consecutiveEmptyRuns + 1 : 0,
                hasDiscoveredListings: $hasDiscovered,
            );
        }

        $failedRuns = $signal->failed ? $current->consecutiveFailedRuns + 1 : 0;
        $parseRuns = $isParseFailureRun ? $current->consecutiveParseFailureRuns + 1 : 0;
        $emptyRuns = match (true) {
            $signal->discoveredCount > 0 => 0,
            $isEmptyAfterHistory => $current->consecutiveEmptyRuns + 1,
            default => $current->consecutiveEmptyRuns,
        };

        $tripReason = match (true) {
            $parseRuns >= $this->config->consecutiveParseFailureRuns => self::REASON_PARSE_FAILURES,
            $failedRuns >= $this->config->consecutiveFailedRuns => self::REASON_FAILED_RUNS,
            $emptyRuns >= $this->config->consecutiveEmptyDiscoveryRuns => self::REASON_EMPTY_DISCOVERY,
            default => null,
        };

        if ($tripReason !== null) {
            return new CircuitSnapshot(
                state: CircuitState::Open,
                openedAt: $now,
                reason: $tripReason,
                cooldownSeconds: $this->config->initialCooldownSeconds,
                consecutiveFailedRuns: $failedRuns,
                consecutiveParseFailureRuns: $parseRuns,
                consecutiveEmptyRuns: $emptyRuns,
                hasDiscoveredListings: $hasDiscovered,
            );
        }

        return new CircuitSnapshot(
            state: CircuitState::Closed,
            openedAt: null,
            reason: null,
            cooldownSeconds: null,
            consecutiveFailedRuns: $failedRuns,
            consecutiveParseFailureRuns: $parseRuns,
            consecutiveEmptyRuns: $emptyRuns,
            hasDiscoveredListings: $hasDiscovered,
        );
    }

    public function reset(CircuitSnapshot $current): CircuitSnapshot
    {
        return CircuitSnapshot::closed($current->hasDiscoveredListings);
    }

    private function isParseFailureRun(RunOutcomeSignal $signal): bool
    {
        if ($signal->parseOrInvalidCount > 0 && ! $signal->succeeded && $signal->discoveredCount === 0) {
            return true;
        }

        if ($signal->evaluatedCount < $this->config->parseFailureMinSample) {
            return false;
        }

        return ($signal->parseOrInvalidCount / $signal->evaluatedCount) >= $this->config->parseFailureRatioThreshold;
    }
}

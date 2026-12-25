<?php

namespace App\Modules\Sources\Domain;

use DateTimeImmutable;

/**
 * Pure per-source circuit breaker state machine (docs/09, section 5; docs/02,
 * section 8).
 *
 * Nothing here stops a source for good: every trip is a pause that ends by
 * itself, and only the kill switch and the policy are hard stops.
 *
 * - AccessBlocked opens the breaker immediately with its own, longer initial
 *   cooldown, doubled on every further block up to `maxCooldownSeconds`.
 * - Repeated parse/invalid runs above threshold, consecutive failed runs, or
 *   repeated empty discoveries for a source that previously returned listings
 *   open the breaker with an initial cooldown.
 * - After the cooldown elapses, the effective state becomes half-open for one
 *   probe run. A probe that read anything (succeeded or partial) closes the
 *   breaker; a failed, blocked, parse-failure or empty probe re-opens it with
 *   a doubled cooldown capped at `maxCooldownSeconds`.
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
            $alreadyBlocked = $current->state === CircuitState::Open && $current->reason === self::REASON_ACCESS_BLOCKED;

            if ($alreadyBlocked && $current->isOpenAt($now)) {
                // A second run reporting the same block must not lengthen a pause that has not been probed yet.
                return $current;
            }

            $initial = min($this->config->maxCooldownSeconds, $this->config->accessBlockedInitialCooldownSeconds);

            return new CircuitSnapshot(
                state: CircuitState::Open,
                openedAt: $now,
                reason: self::REASON_ACCESS_BLOCKED,
                cooldownSeconds: $alreadyBlocked
                    ? min($this->config->maxCooldownSeconds, max($initial, ($current->cooldownSeconds ?? $initial) * 2))
                    : $initial,
                consecutiveFailedRuns: $current->consecutiveFailedRuns + 1,
                consecutiveParseFailureRuns: $current->consecutiveParseFailureRuns,
                consecutiveEmptyRuns: $current->consecutiveEmptyRuns,
                hasDiscoveredListings: $hasDiscovered,
            );
        }

        $isParseFailureRun = $this->isParseFailureRun($signal);
        $isEmptyAfterHistory = $current->hasDiscoveredListings && $signal->discoveredCount === 0 && ! $signal->failed;

        if ($current->effectiveStateAt($now) === CircuitState::HalfOpen) {
            if (! $signal->failed && ! $isParseFailureRun && ! $isEmptyAfterHistory) {
                return CircuitSnapshot::closed($hasDiscovered);
            }

            $baseCooldown = $current->cooldownSeconds ?? $this->config->initialCooldownSeconds;
            $nextCooldown = min($this->config->maxCooldownSeconds, max($this->config->initialCooldownSeconds, $baseCooldown * 2));
            $reason = match (true) {
                $isParseFailureRun => self::REASON_PARSE_FAILURES,
                $isEmptyAfterHistory => self::REASON_EMPTY_DISCOVERY,
                default => self::REASON_FAILED_RUNS,
            };

            return new CircuitSnapshot(
                state: CircuitState::Open,
                openedAt: $now,
                reason: $reason,
                cooldownSeconds: $nextCooldown,
                // The counters of a failed probe only grow, so the incident's streak keeps counting.
                consecutiveFailedRuns: $current->consecutiveFailedRuns + ($signal->failed ? 1 : 0),
                consecutiveParseFailureRuns: $current->consecutiveParseFailureRuns + ($isParseFailureRun ? 1 : 0),
                consecutiveEmptyRuns: $current->consecutiveEmptyRuns + ($isEmptyAfterHistory ? 1 : 0),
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

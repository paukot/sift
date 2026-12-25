<?php

namespace Tests\Unit\Sources;

use App\Modules\Sources\Domain\CircuitBreaker;
use App\Modules\Sources\Domain\CircuitBreakerConfig;
use App\Modules\Sources\Domain\CircuitSnapshot;
use App\Modules\Sources\Domain\CircuitState;
use App\Modules\Sources\Domain\RunOutcomeSignal;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class CircuitBreakerTest extends TestCase
{
    private CircuitBreaker $breaker;

    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();

        $this->breaker = new CircuitBreaker(new CircuitBreakerConfig(
            parseFailureRatioThreshold: 0.5,
            parseFailureMinSample: 5,
            consecutiveParseFailureRuns: 3,
            consecutiveFailedRuns: 3,
            consecutiveEmptyDiscoveryRuns: 2,
            initialCooldownSeconds: 900,
            maxCooldownSeconds: 3600,
            accessBlockedInitialCooldownSeconds: 1800,
        ));
        $this->now = new DateTimeImmutable('2026-12-11T12:00:00Z');
    }

    public function test_access_blocked_opens_immediately_with_its_own_pause_that_doubles_on_every_refused_probe(): void
    {
        $blocked = new RunOutcomeSignal(accessBlocked: true, failed: false, succeeded: false, cancelled: false, discoveredCount: 2);

        $state = $this->breaker->onRunOutcome(CircuitSnapshot::closed(), $blocked, $this->now);

        $this->assertSame(CircuitState::Open, $state->state);
        $this->assertSame(CircuitBreaker::REASON_ACCESS_BLOCKED, $state->reason);
        $this->assertSame(1800, $state->cooldownSeconds);
        $this->assertSame(CircuitState::Open, $state->effectiveStateAt($this->now->modify('+1799 seconds')));
        $this->assertSame(CircuitState::HalfOpen, $state->effectiveStateAt($this->now->modify('+1800 seconds')));

        $probeAt = $this->now->modify('+1800 seconds');
        $again = $this->breaker->onRunOutcome($state, $blocked, $probeAt);
        $this->assertSame(3600, $again->cooldownSeconds);
        $this->assertEquals($probeAt, $again->openedAt);

        $capped = $this->breaker->onRunOutcome($again, $blocked, $probeAt->modify('+3600 seconds'));
        $this->assertSame(3600, $capped->cooldownSeconds, 'Never longer than the maximum.');

        $reset = $this->breaker->reset($state);
        $this->assertSame(CircuitState::Closed, $reset->state);
        $this->assertTrue($reset->hasDiscoveredListings);
    }

    public function test_a_second_report_of_the_same_block_does_not_lengthen_a_pause_that_was_not_probed_yet(): void
    {
        $blocked = new RunOutcomeSignal(accessBlocked: true, failed: false, succeeded: false, cancelled: false);
        $state = $this->breaker->onRunOutcome(CircuitSnapshot::closed(), $blocked, $this->now);

        $again = $this->breaker->onRunOutcome($state, $blocked, $this->now->modify('+10 seconds'));

        $this->assertEquals($state, $again);
    }

    public function test_an_open_breaker_stored_without_a_cooldown_ends_by_itself(): void
    {
        $legacy = new CircuitSnapshot(state: CircuitState::Open, openedAt: $this->now, reason: CircuitBreaker::REASON_ACCESS_BLOCKED, cooldownSeconds: null);

        $this->assertSame(CircuitState::Open, $legacy->effectiveStateAt($this->now->modify('+3599 seconds')));
        $this->assertSame(CircuitState::HalfOpen, $legacy->effectiveStateAt($this->now->modify('+3600 seconds')));
    }

    public function test_a_partial_probe_closes_the_breaker(): void
    {
        $open = new CircuitSnapshot(
            state: CircuitState::Open,
            openedAt: $this->now,
            reason: CircuitBreaker::REASON_FAILED_RUNS,
            cooldownSeconds: 900,
            consecutiveFailedRuns: 3,
            hasDiscoveredListings: true,
        );
        $partial = new RunOutcomeSignal(false, false, false, false, discoveredCount: 10, evaluatedCount: 10, parseOrInvalidCount: 2);

        $closed = $this->breaker->onRunOutcome($open, $partial, $this->now->modify('+900 seconds'));

        $this->assertSame(CircuitState::Closed, $closed->state);
        $this->assertSame(0, $closed->failureStreak());
    }

    public function test_the_failure_streak_keeps_growing_while_probes_fail_for_different_reasons(): void
    {
        $open = new CircuitSnapshot(
            state: CircuitState::Open,
            openedAt: $this->now,
            reason: CircuitBreaker::REASON_PARSE_FAILURES,
            cooldownSeconds: 900,
            consecutiveParseFailureRuns: 3,
            hasDiscoveredListings: true,
        );

        $reopened = $this->breaker->onRunOutcome($open, new RunOutcomeSignal(false, true, false, false), $this->now->modify('+900 seconds'));

        $this->assertSame(CircuitBreaker::REASON_FAILED_RUNS, $reopened->reason);
        $this->assertSame(4, $reopened->failureStreak());
    }

    public function test_parse_failure_ratio_trips_after_consecutive_runs_with_min_sample(): void
    {
        $state = CircuitSnapshot::closed();

        // Below min sample (4 < 5): must not increment parse-failure run streak.
        $state = $this->breaker->onRunOutcome(
            $state,
            new RunOutcomeSignal(false, false, false, false, discoveredCount: 4, evaluatedCount: 4, parseOrInvalidCount: 4),
            $this->now,
        );
        $this->assertSame(0, $state->consecutiveParseFailureRuns);

        // Two runs >= 50% with >= 5 samples stay closed.
        for ($i = 0; $i < 2; $i++) {
            $state = $this->breaker->onRunOutcome(
                $state,
                new RunOutcomeSignal(false, false, false, false, discoveredCount: 6, evaluatedCount: 6, parseOrInvalidCount: 3),
                $this->now,
            );
            $this->assertSame(CircuitState::Closed, $state->state);
        }

        // Third run trips open.
        $state = $this->breaker->onRunOutcome(
            $state,
            new RunOutcomeSignal(false, false, false, false, discoveredCount: 6, evaluatedCount: 6, parseOrInvalidCount: 4),
            $this->now,
        );
        $this->assertSame(CircuitState::Open, $state->state);
        $this->assertSame(CircuitBreaker::REASON_PARSE_FAILURES, $state->reason);
        $this->assertSame(900, $state->cooldownSeconds);
    }

    public function test_consecutive_failed_runs_trip_and_success_resets_counter(): void
    {
        $state = CircuitSnapshot::closed();

        $state = $this->breaker->onRunOutcome($state, new RunOutcomeSignal(false, true, false, false), $this->now);
        $state = $this->breaker->onRunOutcome($state, new RunOutcomeSignal(false, true, false, false), $this->now);
        $this->assertSame(2, $state->consecutiveFailedRuns);
        $this->assertSame(CircuitState::Closed, $state->state);

        // Success resets counter.
        $state = $this->breaker->onRunOutcome($state, new RunOutcomeSignal(false, false, true, false, discoveredCount: 5), $this->now);
        $this->assertSame(0, $state->consecutiveFailedRuns);

        for ($i = 0; $i < 3; $i++) {
            $state = $this->breaker->onRunOutcome($state, new RunOutcomeSignal(false, true, false, false), $this->now);
        }

        $this->assertSame(CircuitState::Open, $state->state);
        $this->assertSame(CircuitBreaker::REASON_FAILED_RUNS, $state->reason);
    }

    public function test_repeated_empty_discovery_trips_only_after_prior_listings(): void
    {
        $state = CircuitSnapshot::closed();

        // Source that never produced listings does not trip on empty runs.
        $state = $this->breaker->onRunOutcome($state, new RunOutcomeSignal(false, false, true, false, discoveredCount: 0), $this->now);
        $state = $this->breaker->onRunOutcome($state, new RunOutcomeSignal(false, false, true, false, discoveredCount: 0), $this->now);
        $this->assertSame(CircuitState::Closed, $state->state);

        // Once it has discovered listings, two consecutive empty runs open the breaker.
        $state = $this->breaker->onRunOutcome($state, new RunOutcomeSignal(false, false, true, false, discoveredCount: 10), $this->now);
        $this->assertTrue($state->hasDiscoveredListings);

        $state = $this->breaker->onRunOutcome($state, new RunOutcomeSignal(false, false, true, false, discoveredCount: 0), $this->now);
        $this->assertSame(CircuitState::Closed, $state->state);

        $state = $this->breaker->onRunOutcome($state, new RunOutcomeSignal(false, false, true, false, discoveredCount: 0), $this->now);
        $this->assertSame(CircuitState::Open, $state->state);
        $this->assertSame(CircuitBreaker::REASON_EMPTY_DISCOVERY, $state->reason);
    }

    public function test_half_open_probe_closes_on_success_or_doubles_cooldown_capped_at_max(): void
    {
        $open = new CircuitSnapshot(
            state: CircuitState::Open,
            openedAt: $this->now,
            reason: CircuitBreaker::REASON_FAILED_RUNS,
            cooldownSeconds: 900,
            consecutiveFailedRuns: 3,
            hasDiscoveredListings: true,
        );

        $this->assertSame(CircuitState::Open, $open->effectiveStateAt($this->now->modify('+899 seconds')));
        $afterCooldown = $this->now->modify('+900 seconds');
        $this->assertSame(CircuitState::HalfOpen, $open->effectiveStateAt($afterCooldown));

        // Failing probe doubles cooldown (900 -> 1800).
        $reopened = $this->breaker->onRunOutcome($open, new RunOutcomeSignal(false, true, false, false), $afterCooldown);
        $this->assertSame(CircuitState::Open, $reopened->state);
        $this->assertSame(1800, $reopened->cooldownSeconds);

        // Second failing probe doubles 1800 -> 3600 (capped at maxCooldownSeconds = 3600).
        $t2 = $afterCooldown->modify('+1800 seconds');
        $reopened2 = $this->breaker->onRunOutcome($reopened, new RunOutcomeSignal(false, true, false, false), $t2);
        $this->assertSame(3600, $reopened2->cooldownSeconds);

        $t3 = $t2->modify('+3600 seconds');
        $reopened3 = $this->breaker->onRunOutcome($reopened2, new RunOutcomeSignal(false, true, false, false), $t3);
        $this->assertSame(3600, $reopened3->cooldownSeconds);

        // Succeeding probe closes breaker.
        $t4 = $t3->modify('+3600 seconds');
        $closed = $this->breaker->onRunOutcome($reopened3, new RunOutcomeSignal(false, false, true, false, discoveredCount: 3), $t4);
        $this->assertSame(CircuitState::Closed, $closed->state);
        $this->assertTrue($closed->hasDiscoveredListings);
    }

    public function test_cancelled_runs_do_not_change_breaker_state_or_counters(): void
    {
        $before = new CircuitSnapshot(CircuitState::Closed, consecutiveFailedRuns: 2, hasDiscoveredListings: true);

        $after = $this->breaker->onRunOutcome($before, new RunOutcomeSignal(false, false, false, true), $this->now);

        $this->assertEquals($before, $after);
    }
}

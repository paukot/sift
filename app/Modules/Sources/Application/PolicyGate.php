<?php

namespace App\Modules\Sources\Application;

use App\Modules\Sources\Domain\CircuitSnapshot;
use App\Modules\Sources\Domain\CircuitState;
use App\Modules\Sources\Domain\DenialReason;
use App\Modules\Sources\Domain\PolicyDecision;
use App\Modules\Sources\Domain\PollingWindow;
use App\Modules\Sources\Domain\RequestTarget;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Shared\Clock\Clock;
use DateTimeZone;
use Illuminate\Cache\RateLimiter;

/**
 * Decides whether one request may leave the application (docs/09, section 3).
 *
 * evaluate() is a pure check of the policy. authorize() adds the per-source
 * rate limit and consumes one unit of it when the request is allowed. Checks
 * run in this order, and the first failure wins: status, source switch, review
 * expiry, circuit breaker, polling window, method, host, forbidden paths,
 * allowlist, rate.
 *
 * `$ignorePollingWindow` is for a run the owner started from the dashboard. The
 * polling window is the owner's own rule about unattended traffic, so it is the
 * only check such a run skips; every other one, the rate limit included, stays.
 */
final readonly class PolicyGate
{
    private const ALLOWED_METHODS = ['GET', 'HEAD'];

    private const RATE_WINDOW_SECONDS = 60;

    public function __construct(
        private Clock $clock,
        private RateLimiter $rateLimiter,
    ) {}

    /**
     * Whether the source as a whole may be acquired from at all: the checks
     * that do not depend on a URL. Used before any run starts, so a disabled,
     * unapproved or expired source never reaches an adapter.
     */
    public function evaluateSource(SourcePolicy $policy, bool $ignorePollingWindow = false): PolicyDecision
    {
        $terms = $policy->terms;

        if (! $terms->status->allowsNetworkAccess()) {
            return PolicyDecision::deny(DenialReason::StatusNotApproved, 'The policy status is '.$terms->status->value.'.');
        }

        if (! $terms->permissions->automatedAccess) {
            return PolicyDecision::deny(DenialReason::StatusNotApproved, 'The policy does not permit automated access.');
        }

        if (! $policy->sourceEnabled) {
            return PolicyDecision::deny(DenialReason::SourceDisabled, 'The source is disabled.');
        }

        if ($terms->isReviewExpired($this->clock->now())) {
            return PolicyDecision::deny(DenialReason::ReviewExpired, 'The policy review has expired or has no next review date.');
        }

        $circuitDecision = $this->evaluateCircuit($policy->circuitState());

        if ($circuitDecision->isDenied()) {
            return $circuitDecision;
        }

        return $ignorePollingWindow ? PolicyDecision::allow() : $this->evaluatePollingWindow($terms->pollingWindow);
    }

    private function evaluateCircuit(CircuitSnapshot $circuit): PolicyDecision
    {
        $now = $this->clock->now()->toDateTimeImmutable();

        if ($circuit->effectiveStateAt($now) !== CircuitState::Open) {
            return PolicyDecision::allow();
        }

        $reason = $circuit->reason ?? 'failures';

        if ($circuit->requiresManualReset()) {
            return PolicyDecision::deny(
                DenialReason::CircuitOpen,
                'The circuit breaker is open ('.$reason.') until you reset it.',
            );
        }

        $endsAt = $circuit->cooldownEndsAt();
        $when = $endsAt === null ? '' : ' Next probe after '.$endsAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i \U\T\C').'.';

        return PolicyDecision::deny(
            DenialReason::CircuitOpen,
            'The circuit breaker is open ('.$reason.').'.$when,
            $circuit->remainingCooldownSeconds($now),
        );
    }

    public function evaluate(SourcePolicy $policy, string $method, string $url, bool $ignorePollingWindow = false): PolicyDecision
    {
        $terms = $policy->terms;

        $sourceDecision = $this->evaluateSource($policy, $ignorePollingWindow);

        if ($sourceDecision->isDenied()) {
            return $sourceDecision;
        }

        if (! in_array(strtoupper($method), self::ALLOWED_METHODS, true)) {
            return PolicyDecision::deny(DenialReason::MethodNotAllowed, 'Only GET and HEAD requests are allowed.');
        }

        $target = RequestTarget::fromUrl($url);

        if ($target === null || ! $terms->allowsHost($target->host)) {
            return PolicyDecision::deny(DenialReason::HostNotAllowed, 'The host is not on the policy allowlist.');
        }

        if ($terms->forbidsPath($target)) {
            return PolicyDecision::deny(DenialReason::PathForbidden, 'The path is forbidden by the policy.');
        }

        if (! $terms->allowsPath($target)) {
            return PolicyDecision::deny(DenialReason::PathNotAllowed, 'The path is not on the policy allowlist.');
        }

        return PolicyDecision::allow();
    }

    /**
     * Outside the polling window the source is closed: no request, from any
     * caller or redirect hop. The denial is transient and carries the seconds
     * until the next opening.
     */
    private function evaluatePollingWindow(?PollingWindow $window): PolicyDecision
    {
        if ($window === null) {
            return PolicyDecision::allow();
        }

        $now = $this->clock->now();

        if ($window->contains($now)) {
            return PolicyDecision::allow();
        }

        return PolicyDecision::deny(
            DenialReason::OutsidePollingWindow,
            'The source is only polled '.$window->describe().'. The next opening is '.$window->formatLocal($window->nextOpening($now)).'.',
            $window->secondsUntilOpening($now),
        );
    }

    public function authorize(SourcePolicy $policy, string $method, string $url, bool $ignorePollingWindow = false): PolicyDecision
    {
        $decision = $this->evaluate($policy, $method, $url, $ignorePollingWindow);

        if ($decision->isDenied()) {
            return $decision;
        }

        $key = 'sources:rate:'.$policy->sourceCode;
        $limit = $policy->terms->requestsPerMinute;

        if ($this->rateLimiter->tooManyAttempts($key, $limit)) {
            return PolicyDecision::deny(
                DenialReason::RateLimited,
                'The source request rate limit is reached.',
                $this->rateLimiter->availableIn($key),
            );
        }

        $this->rateLimiter->hit($key, self::RATE_WINDOW_SECONDS);

        return PolicyDecision::allow();
    }
}

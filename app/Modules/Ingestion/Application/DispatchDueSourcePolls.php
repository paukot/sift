<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\IngestionRunRepository;
use App\Modules\Ingestion\Application\Contracts\PollDispatcher;
use App\Modules\Ingestion\Application\Data\PollRequest;
use App\Modules\Ingestion\Domain\PollSchedule;
use App\Modules\Ingestion\Domain\RunSlot;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PolicyGate;
use App\Modules\Sources\Application\SourceAdapterRegistry;
use App\Modules\Sources\Domain\CircuitState;
use App\Modules\Sources\Domain\DenialReason;
use App\Modules\Sources\Domain\PolicyDecision;
use App\Shared\Clock\Clock;
use App\Shared\Observability\CorrelationId;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

/**
 * The scheduler's decision (docs/04, section 4.1): one `PollSource` request
 * per enabled source whose policy allows network access, which has an adapter
 * and whose next due time has passed. Disabled, unapproved and expired
 * sources are never dispatched. Nothing else stops a source for good; these
 * states only hold it back for a while:
 *
 * - its circuit breaker paused it after failures or a refused access. The
 *   policy gate denies it until the cooldown ends; then exactly one probe run
 *   is dispatched at once, without waiting for the poll interval, and its
 *   outcome closes the breaker or doubles the pause;
 * - an earlier run is still fetching detail pages;
 * - its latest run carries a not-before time from a Retry-After hint that has
 *   not passed yet.
 *
 * A source whose polling window is closed is skipped too: no run, no error and
 * no job, so nothing is requested at night or at the weekend.
 *
 * Only the clock and the database decide, so the result is the same for the
 * same state.
 */
final readonly class DispatchDueSourcePolls
{
    public function __construct(
        private SourceRepository $sources,
        private GetEffectivePolicy $effectivePolicy,
        private PolicyGate $gate,
        private SourceAdapterRegistry $adapters,
        private IngestionRunRepository $runs,
        private PollSchedule $schedule,
        private PollDispatcher $dispatcher,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return list<string> Codes of the sources a poll was dispatched for.
     */
    public function __invoke(CorrelationId $correlationId): array
    {
        $now = $this->clock->now();
        $slot = RunSlot::scheduled($now);
        $dispatched = [];

        foreach ($this->sources->enabledSourceCodes() as $code) {
            $policy = ($this->effectivePolicy)($code);
            $identity = $this->sources->identityOf($code);

            if ($policy === null || $identity === null) {
                continue;
            }

            $decision = $this->gate->evaluateSource($policy);

            if ($decision->reason === DenialReason::OutsidePollingWindow) {
                $this->logSkippedOutsideWindow($code, $decision, $now->toDateTimeImmutable());

                continue;
            }

            if ($decision->isDenied() || ! $this->adapters->has($code)) {
                continue;
            }

            $isProbe = $policy->circuitState()->effectiveStateAt($now->toDateTimeImmutable()) === CircuitState::HalfOpen;

            if ($this->isHeldBack($identity->id, $isProbe, $now->toDateTimeImmutable())) {
                continue;
            }

            $lastRunAt = $this->runs->latestCreatedAt($identity->id);

            // A probe is due the moment its pause ends: the pause already was the wait.
            if (! $isProbe && ! $this->schedule->isDue($code, $lastRunAt, $now->toDateTimeImmutable())) {
                continue;
            }

            $this->dispatcher->dispatch(new PollRequest($code, $slot, $correlationId));
            $dispatched[] = $code;
        }

        return $dispatched;
    }

    /**
     * A closed polling window is not a failure: no run, no error, no job. The
     * skip is only visible at debug level.
     */
    private function logSkippedOutsideWindow(string $sourceCode, PolicyDecision $decision, DateTimeImmutable $now): void
    {
        $opensAt = $decision->retryAfterSeconds === null ? null : $now->modify('+'.$decision->retryAfterSeconds.' seconds');

        $this->logger->debug('scheduler.source.skipped', [
            'source_code' => $sourceCode,
            'reason' => DenialReason::OutsidePollingWindow->value,
            'next_opening_at' => $opensAt?->format('Y-m-d\TH:i:s\Z'),
        ]);
    }

    private function isHeldBack(string $sourceId, bool $isProbe, DateTimeImmutable $now): bool
    {
        if ($this->runs->hasOpenFetchingRun($sourceId)) {
            return true;
        }

        if ($isProbe) {
            // Only one probe run may run while the circuit is half-open.
            return $this->runs->hasUnfinishedRun($sourceId);
        }

        $notBefore = $this->runs->retryNotBefore($sourceId);

        return $notBefore !== null && $notBefore > $now;
    }
}

<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\IngestionRunRepository;
use App\Modules\Ingestion\Application\Data\PollLimits;
use App\Modules\Ingestion\Application\Data\PollOutcome;
use App\Modules\Ingestion\Application\Data\PollRequest;
use App\Modules\Ingestion\Domain\IngestionRun;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\RunCounts;
use App\Modules\Ingestion\Domain\SourceNotPollable;
use App\Modules\Sources\Application\Contracts\SourceAdapter;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Application\Data\DiscoveryCursor;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Application\Data\SourceCapabilities;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PolicyGate;
use App\Modules\Sources\Application\RecordSourceHealth;
use App\Modules\Sources\Application\RequestCounter;
use App\Modules\Sources\Application\SourceAdapterRegistry;
use App\Modules\Sources\Domain\DenialReason;
use App\Modules\Sources\Domain\Failure\AccessBlocked;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Domain\Failure\PolicyBlocked;
use App\Modules\Sources\Domain\Failure\RateLimited;
use App\Modules\Sources\Domain\Failure\ResponseRejected;
use App\Modules\Sources\Domain\Failure\SourceFailure;
use App\Modules\Sources\Domain\SourceHealth;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Shared\Clock\Clock;
use App\Shared\Observability\LogContext;
use Carbon\CarbonImmutable;
use Psr\Log\LoggerInterface;

/**
 * Runs one poll of one source: discovery, then a bounded fetch and normalize
 * of every discovered reference (docs/04, sections 4.1 to 4.4).
 *
 * Phase 1 only counts what it sees and records errors. It stores no listing,
 * snapshot or observation. Every request still goes through the policy gate
 * inside the adapter's client, and the source-level policy is checked here
 * first, so a disabled or unapproved source never reaches an adapter.
 *
 * Failures map to run statuses (docs/04, section 9):
 * - policy denied before the run: blocked (cancelled when only the kill switch is off), no request;
 * - polling window closed, before or during the run: cancelled and deferred, no error and no health
 *   change, so a source is never reported as faulty merely because it is outside working hours;
 * - AccessBlocked: blocked, source health Incident, never retried;
 * - retryable (transport, rate limit, throttling): the run goes back to queued
 *   and the job retries; after the last attempt it is failed;
 * - invalid or changed data of one listing: error recorded, run continues, and
 *   ends partial (or failed when no listing could be normalized).
 */
final readonly class RunSourcePoll
{
    /** A Retry-After of zero must not release a job at once and burn its attempts. */
    private const MIN_RETRY_SECONDS = 5;

    /** The longest a job waits in the queue; it stays below the job's unique lock. */
    private const MAX_IN_JOB_RETRY_SECONDS = 600;

    public function __construct(
        private SourceRepository $sources,
        private GetEffectivePolicy $effectivePolicy,
        private PolicyGate $gate,
        private SourceAdapterRegistry $adapters,
        private StartIngestionRun $startRun,
        private CompleteIngestionRun $completeRun,
        private RecordIngestionError $recordError,
        private IngestionRunRepository $runs,
        private RecordSourceHealth $recordHealth,
        private PollLimits $limits,
        private LogContext $logContext,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws SourceNotPollable When the source or its policy does not exist, so no run can be recorded.
     */
    public function __invoke(PollRequest $request, int $attempt, int $maxAttempts): PollOutcome
    {
        $code = $request->sourceCode;
        $identity = $this->sources->identityOf($code) ?? throw SourceNotPollable::unknown($code);
        $policy = ($this->effectivePolicy)($code) ?? throw SourceNotPollable::withoutPolicy($code);

        $this->logContext->add([
            LogContext::SOURCE_CODE => $code,
            LogContext::SOURCE_POLICY_VERSION => $policy->version,
        ]);

        $started = ($this->startRun)($identity, $policy, $request->slot, $request->correlationId);
        $run = $started->run;
        $this->logContext->add([LogContext::INGESTION_RUN_ID => $run->id]);

        if ($run->status->isTerminal()) {
            $this->logger->info('ingestion.run.duplicate_ignored', ['status' => $run->status->value, 'outcome' => 'duplicate']);

            return PollOutcome::duplicate($run->id, $run->status);
        }

        $startedAt = $this->clock->now();
        $decision = $this->gate->evaluateSource($policy);

        if ($decision->isDenied() && $decision->reason !== null) {
            return $this->refuse($run, $decision->reason, (string) $decision->detail);
        }

        if (! $this->adapters->has($code)) {
            return $this->refuse($run, null, 'No adapter is registered for this source.');
        }

        $progress = new PollProgress;
        $counter = new RequestCounter;
        $counter->afterEachRequest(fn () => $this->runs->saveCounts($run->id, $this->countsOf($progress, $counter)));
        $adapter = $this->adapters->adapterFor($code, [], $counter);
        $capabilities = $adapter->capabilities();

        $this->logContext->add([LogContext::ADAPTER_VERSION => $capabilities->adapterVersion]);
        $this->runs->markRunning($run->id, $capabilities->adapterVersion, $startedAt->toDateTimeImmutable());
        $this->logger->info('ingestion.run.started', ['attempt' => $attempt, 'trigger' => $run->trigger->value]);

        try {
            $this->acquire($adapter, $capabilities, $policy, $run, $progress);
        } catch (SourceFailure $failure) {
            return $this->handleFailure($run, $code, $failure, $progress, $counter, $attempt, $maxAttempts, $this->elapsedMilliseconds($startedAt));
        }

        return $this->finishAcquired($run, $code, $progress, $counter, $this->elapsedMilliseconds($startedAt));
    }

    /**
     * @throws SourceFailure Failures that stop the whole run; per-listing data problems are recorded and skipped.
     */
    private function acquire(
        SourceAdapter $adapter,
        SourceCapabilities $capabilities,
        SourcePolicy $policy,
        IngestionRun $run,
        PollProgress $progress,
    ): void {
        $maxPages = min($capabilities->maxDiscoveryPagesPerRun ?? $this->limits->maxDiscoveryPages, $this->limits->maxDiscoveryPages);
        $context = new NormalizationContext(
            sourceCode: $policy->sourceCode,
            policyVersion: $policy->version,
            parserVersion: $capabilities->adapterVersion,
            normalizedAt: $this->clock->now()->toDateTimeImmutable(),
            mayKeepDescription: $policy->terms->permissions->storeDescription,
        );

        $cursor = DiscoveryCursor::initial();

        while ($progress->pages < $maxPages) {
            $page = $adapter->discover($cursor, $policy);
            $progress->pages++;
            $progress->discovered += count($page->references);

            foreach ($page->references as $reference) {
                if ($progress->fetched >= $this->limits->maxListingsPerRun) {
                    $progress->truncated = true;

                    return;
                }

                $progress->fetched++;

                try {
                    $adapter->normalize($adapter->fetch($reference, $policy), $context);
                    $progress->normalized++;
                } catch (InvalidDomainData|ResponseRejected $invalid) {
                    $progress->invalid++;
                    $this->recordError->fromFailure($run->id, $invalid, $reference->externalId);
                }
            }

            if ($page->nextCursor === null) {
                return;
            }

            $cursor = $page->nextCursor;
        }

        $progress->truncated = true;
    }

    private function finishAcquired(IngestionRun $run, string $sourceCode, PollProgress $progress, RequestCounter $counter, int $durationMilliseconds): PollOutcome
    {
        $status = match (true) {
            $progress->invalid === 0 => IngestionRunStatus::Succeeded,
            $progress->normalized === 0 => IngestionRunStatus::Failed,
            default => IngestionRunStatus::Partial,
        };

        $this->complete($run, $status, $progress, $counter, $durationMilliseconds);
        ($this->recordHealth)(
            $sourceCode,
            $status === IngestionRunStatus::Succeeded ? SourceHealth::Healthy : SourceHealth::Degraded,
        );
        $this->logger->info('ingestion.run.finished', [
            'status' => $status->value,
            'discovered' => $progress->discovered,
            'normalized' => $progress->normalized,
            'invalid' => $progress->invalid,
            'requests' => $counter->count(),
            'duration_ms' => $durationMilliseconds,
        ]);

        return PollOutcome::finished($run->id, $status);
    }

    private function handleFailure(
        IngestionRun $run,
        string $sourceCode,
        SourceFailure $failure,
        PollProgress $progress,
        RequestCounter $counter,
        int $attempt,
        int $maxAttempts,
        int $durationMilliseconds,
    ): PollOutcome {
        if ($failure instanceof PolicyBlocked && $failure->reason === DenialReason::OutsidePollingWindow) {
            return $this->deferOutsidePollingWindow($run, $this->countsOf($progress, $counter), $progress->metrics($durationMilliseconds), $failure->getMessage());
        }

        $this->recordError->fromFailure($run->id, $failure);

        $logFields = [
            'failure_category' => $failure->category()->value,
            'reason_code' => $failure->reasonCode,
            'retryable' => $failure->isRetryable(),
            'attempt' => $attempt,
        ];

        if ($failure instanceof AccessBlocked) {
            $this->complete($run, IngestionRunStatus::Blocked, $progress, $counter, $durationMilliseconds);
            ($this->recordHealth)($sourceCode, SourceHealth::Incident);
            $this->logger->error('ingestion.run.access_blocked', $logFields + ['status' => 'blocked']);

            return PollOutcome::finished($run->id, IngestionRunStatus::Blocked);
        }

        if ($failure instanceof PolicyBlocked && ! $failure->isRetryable()) {
            $this->complete($run, IngestionRunStatus::Blocked, $progress, $counter, $durationMilliseconds);
            $this->logger->warning('ingestion.run.policy_blocked', $logFields + ['status' => 'blocked']);

            return PollOutcome::finished($run->id, IngestionRunStatus::Blocked);
        }

        if ($failure->isRetryable()) {
            $hint = $this->retryAfterSecondsOf($failure);

            if ($hint !== null && ($hint > self::MAX_IN_JOB_RETRY_SECONDS || $attempt >= $maxAttempts)) {
                return $this->failAndHold($run, $sourceCode, $progress, $counter, $durationMilliseconds, $hint, $logFields);
            }

            if ($attempt < $maxAttempts) {
                $delay = $hint === null ? null : max(self::MIN_RETRY_SECONDS, $hint);

                $this->runs->markQueued($run->id, $this->countsOf($progress, $counter));

                if ($delay !== null) {
                    $this->runs->holdUntil($run->id, $this->clock->now()->addSeconds($delay)->toDateTimeImmutable());
                }

                $this->logger->warning('ingestion.run.retry_scheduled', $logFields + ['retry_after_seconds' => $delay]);

                return PollOutcome::retry($run->id, $delay);
            }
        }

        $this->complete($run, IngestionRunStatus::Failed, $progress, $counter, $durationMilliseconds);
        ($this->recordHealth)($sourceCode, SourceHealth::Degraded);
        $this->logger->error('ingestion.run.failed', $logFields + ['status' => 'failed']);

        return PollOutcome::finished($run->id, IngestionRunStatus::Failed);
    }

    /**
     * A Retry-After hint longer than a job may wait: the run ends as failed and
     * the scheduler is told not to poll before the hint has passed. Waiting in
     * the queue would outlive the job's unique lock.
     *
     * @param  array<string, scalar|null>  $logFields
     */
    private function failAndHold(
        IngestionRun $run,
        string $sourceCode,
        PollProgress $progress,
        RequestCounter $counter,
        int $durationMilliseconds,
        int $holdSeconds,
        array $logFields,
    ): PollOutcome {
        $this->complete($run, IngestionRunStatus::Failed, $progress, $counter, $durationMilliseconds);
        $this->runs->holdUntil($run->id, $this->clock->now()->addSeconds($holdSeconds)->toDateTimeImmutable());
        ($this->recordHealth)($sourceCode, SourceHealth::Degraded);
        $this->logger->error('ingestion.run.failed', $logFields + ['status' => 'failed', 'hold_seconds' => $holdSeconds]);

        return PollOutcome::finished($run->id, IngestionRunStatus::Failed);
    }

    /**
     * End a run before any request: nothing was sent. Only the kill switch
     * cancels; every other denial (status, expiry, missing adapter) blocks.
     */
    private function refuse(IngestionRun $run, ?DenialReason $reason, string $detail): PollOutcome
    {
        if ($reason === DenialReason::OutsidePollingWindow) {
            return $this->deferOutsidePollingWindow($run, RunCounts::none(), [], $detail);
        }

        $status = $reason === DenialReason::SourceDisabled ? IngestionRunStatus::Cancelled : IngestionRunStatus::Blocked;
        $code = $reason->value ?? 'no_adapter_registered';

        ($this->recordError)($run->id, 'policy_blocked', $code, $detail, false);
        ($this->completeRun)($run->id, $status, RunCounts::none(), ['reason' => $code]);
        $this->logger->warning('ingestion.run.refused', ['status' => $status->value, 'reason_code' => $code, 'requests' => 0]);

        return PollOutcome::finished($run->id, $status);
    }

    /**
     * The polling window is closed: the run is cancelled and nothing else
     * changes. It records no error and leaves the source health alone, since a
     * closed window is the normal state outside working hours, not a fault.
     * The scheduler starts the next poll after the window opens.
     *
     * @param  array<string, scalar|null>  $metrics
     */
    private function deferOutsidePollingWindow(IngestionRun $run, RunCounts $counts, array $metrics, string $detail): PollOutcome
    {
        ($this->completeRun)($run->id, IngestionRunStatus::Cancelled, $counts, $metrics + ['reason' => DenialReason::OutsidePollingWindow->value]);
        $this->logger->info('ingestion.run.deferred', [
            'status' => IngestionRunStatus::Cancelled->value,
            'reason_code' => DenialReason::OutsidePollingWindow->value,
            'detail' => $detail,
            'requests' => $counts->requests,
        ]);

        return PollOutcome::finished($run->id, IngestionRunStatus::Cancelled);
    }

    private function complete(IngestionRun $run, IngestionRunStatus $status, PollProgress $progress, RequestCounter $counter, int $durationMilliseconds): void
    {
        ($this->completeRun)($run->id, $status, $this->countsOf($progress, $counter), $progress->metrics($durationMilliseconds));
    }

    private function elapsedMilliseconds(CarbonImmutable $startedAt): int
    {
        return max(0, $this->clock->now()->getTimestampMs() - $startedAt->getTimestampMs());
    }

    private function countsOf(PollProgress $progress, RequestCounter $counter): RunCounts
    {
        return RunCounts::none()->withRequests($counter->count())->withDiscovered($progress->discovered);
    }

    private function retryAfterSecondsOf(SourceFailure $failure): ?int
    {
        return match (true) {
            $failure instanceof RateLimited, $failure instanceof PolicyBlocked => $failure->retryAfterSeconds,
            default => null,
        };
    }
}

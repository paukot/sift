<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\FetchTaskRepository;
use App\Modules\Ingestion\Application\Contracts\IngestionRunRepository;
use App\Modules\Ingestion\Application\Data\PollOutcome;
use App\Modules\Ingestion\Application\Data\PollRequest;
use App\Modules\Ingestion\Domain\DiscoveryCursorConflict;
use App\Modules\Ingestion\Domain\IngestionRun;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\QuarantineStage;
use App\Modules\Ingestion\Domain\RunCounts;
use App\Modules\Ingestion\Domain\SourceNotPollable;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PolicyGate;
use App\Modules\Sources\Application\RecordSourceHealth;
use App\Modules\Sources\Application\RecordSourceRunOutcome;
use App\Modules\Sources\Application\RequestCounter;
use App\Modules\Sources\Application\SourceAdapterRegistry;
use App\Modules\Sources\Domain\DenialReason;
use App\Modules\Sources\Domain\Failure\AccessBlocked;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Domain\Failure\ParseChanged;
use App\Modules\Sources\Domain\Failure\PolicyBlocked;
use App\Modules\Sources\Domain\Failure\RateLimited;
use App\Modules\Sources\Domain\Failure\ResponseRejected;
use App\Modules\Sources\Domain\Failure\RetryableTransport;
use App\Modules\Sources\Domain\Failure\SourceFailure;
use App\Modules\Sources\Domain\RunOutcomeSignal;
use App\Modules\Sources\Domain\SourceHealth;
use App\Shared\Clock\Clock;
use App\Shared\Observability\LogContext;
use Carbon\CarbonImmutable;
use Psr\Log\LoggerInterface;

/**
 * Runs one poll of one source (docs/04, sections 4.1 to 4.4): it opens the
 * run, checks the source-level policy, hands discovery to DiscoverSource and
 * maps the outcome or failure to a run status.
 *
 * DiscoverSource commits discovery page by page together with a durable
 * cursor, so a retried attempt of this run resumes at the next page, with its
 * tallies, instead of starting again. Every request still goes through the
 * policy gate inside the adapter's client, and the source-level policy is
 * checked here first, so a disabled or unapproved source never reaches an
 * adapter. When discovery ends, FinalizeIngestionRun gives the run its final
 * status, or leaves it `running` while its detail-fetch tasks are open; it
 * also applies the listing lifecycle after a complete, successful run.
 *
 * Failures map to run statuses (docs/04, section 9):
 * - policy denied before the run: blocked (cancelled when only the kill switch is off), no request;
 * - polling window closed, before or during the run: cancelled and deferred, no error and no health
 *   change, so a source is never reported as faulty merely because it is outside working hours;
 * - AccessBlocked: blocked. The circuit breaker pauses the source and probes it again by itself
 *   when the pause ends;
 * - a request our policy forbids for good (a path or host off the allowlist): blocked, and counted
 *   as a failed run, so repeats back off instead of holding the source;
 * - our own policy gate throttling the run (its rate limit or concurrency
 *   slot): the run goes back to queued and the job waits for the budget. This
 *   is a free deferral: it records no error, changes no health and does not
 *   count as an attempt, so a discovery longer than one minute's request
 *   budget still finishes;
 * - other retryable failures (transport, the site's own rate limit, a cursor
 *   conflict): the run goes back to queued and the job retries; after the last
 *   attempt it is failed;
 * - invalid or changed data of one listing: error recorded, run continues, and
 *   ends partial (or failed when no listing could be normalized).
 */
final readonly class RunSourcePoll
{
    /** A Retry-After of zero must not release a job at once and burn its attempts. */
    private const MIN_RETRY_SECONDS = 5;

    /** The longest a job waits in the queue; it stays below the job's unique lock. */
    private const MAX_IN_JOB_RETRY_SECONDS = 600;

    /** Run metric: how many deliveries only waited for our own throttle. */
    public const METRIC_THROTTLE_DEFERRALS = 'throttle_deferrals';

    /** A throttle wait ends a second after the budget frees, never on its edge. */
    private const THROTTLE_MARGIN_SECONDS = 1;

    public function __construct(
        private SourceRepository $sources,
        private GetEffectivePolicy $effectivePolicy,
        private PolicyGate $gate,
        private SourceAdapterRegistry $adapters,
        private StartIngestionRun $startRun,
        private CompleteIngestionRun $completeRun,
        private RecordIngestionError $recordError,
        private QuarantineRecord $quarantine,
        private IngestionRunRepository $runs,
        private RecordSourceHealth $recordHealth,
        private RecordSourceRunOutcome $recordRunOutcome,
        private DiscoverSource $discoverSource,
        private FetchTaskRepository $tasks,
        private FinalizeIngestionRun $finalizeRun,
        private LogContext $logContext,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param  int  $attempt  The queue's delivery number. Deliveries that only waited for our own
     *                        throttle are recorded on the run and not counted against $maxAttempts.
     *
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

        if (($run->metrics['phase'] ?? null) === FinalizeIngestionRun::PHASE_FETCHING) {
            $this->logger->info('ingestion.run.duplicate_ignored', ['status' => $run->status->value, 'outcome' => 'fetching']);

            return PollOutcome::duplicate($run->id, $run->status);
        }

        $throttleDeferrals = $this->throttleDeferralsOf($run);
        $attempt = max(1, $attempt - $throttleDeferrals);
        $startedAt = $this->clock->now();
        $decision = $this->gate->evaluateSource($policy, $request->slot->ignoresPollingWindow());

        if ($decision->isDenied() && $decision->reason !== null) {
            return $this->refuse($run, $decision->reason, (string) $decision->detail);
        }

        if (! $this->adapters->has($code)) {
            return $this->refuse($run, null, 'No adapter is registered for this source.');
        }

        $progress = new PollProgress;
        $progress->requestsBefore = $run->counts->requests;
        $progress->bytesBefore = is_int($run->metrics['bytes_downloaded'] ?? null) ? $run->metrics['bytes_downloaded'] : 0;
        $counter = new RequestCounter;
        $counter->afterEachRequest(fn () => $this->runs->saveCounts($run->id, $this->countsOf($progress, $counter)));
        $adapter = $this->adapters->adapterFor($code, [], $counter, $request->slot->ignoresPollingWindow());
        $capabilities = $adapter->capabilities();

        $this->logContext->add([LogContext::ADAPTER_VERSION => $capabilities->adapterVersion]);
        $this->runs->markRunning($run->id, $capabilities->adapterVersion, $startedAt->toDateTimeImmutable());
        $this->logger->info('ingestion.run.started', ['attempt' => $attempt, 'trigger' => $run->trigger->value]);

        try {
            ($this->discoverSource)(
                $run,
                $identity,
                $policy,
                $adapter,
                $progress,
                fn () => $this->runs->saveCounts($run->id, $this->countsOf($progress, $counter)),
            );
        } catch (SourceFailure $failure) {
            if ($this->isOwnThrottle($failure)) {
                return $this->deferForThrottle($run, $failure, $progress, $counter, $throttleDeferrals);
            }

            return $this->handleFailure($run, $code, $failure, $progress, $counter, $attempt, $maxAttempts, $this->elapsedMilliseconds($startedAt));
        } catch (DiscoveryCursorConflict) {
            $conflict = new RetryableTransport('The discovery cursor was moved by another worker.', $code, 'cursor_conflict');

            return $this->handleFailure($run, $code, $conflict, $progress, $counter, $attempt, $maxAttempts, $this->elapsedMilliseconds($startedAt));
        }

        return $this->finishAcquired($run, $progress, $counter, $this->elapsedMilliseconds($startedAt));
    }

    /**
     * Discovery is over. The run's tallies are stored and FinalizeIngestionRun
     * decides what happens next: a run without fetch tasks (every inline
     * source) ends here; a run whose tasks are still open stays `running` in
     * the `fetching` phase until the last task finishes.
     */
    private function finishAcquired(IngestionRun $run, PollProgress $progress, RequestCounter $counter, int $durationMilliseconds): PollOutcome
    {
        $this->runs->saveCounts($run->id, $this->countsOf($progress, $counter));
        $this->runs->mergeMetrics($run->id, $this->metricsOf($progress, $counter, $durationMilliseconds) + (
            $this->tasks->summaryOf($run->id)->total() > 0 ? ['phase' => FinalizeIngestionRun::PHASE_FETCHING] : []
        ));

        $status = ($this->finalizeRun)($run->id);

        if ($status === null) {
            $this->logger->info('ingestion.run.fetching', [
                'discovered' => $progress->discovered,
                'requests' => $counter->count(),
                'duration_ms' => $durationMilliseconds,
            ]);

            return PollOutcome::finished($run->id, IngestionRunStatus::Running);
        }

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
            return $this->deferOutsidePollingWindow($run, $this->countsOf($progress, $counter), $this->metricsOf($progress, $counter, $durationMilliseconds), $failure->getMessage());
        }

        $this->recordError->fromFailure($run->id, $failure);

        if ($failure instanceof ParseChanged || $failure instanceof InvalidDomainData || $failure instanceof ResponseRejected) {
            $stage = $failure instanceof ResponseRejected ? QuarantineStage::Fetch : QuarantineStage::Discover;
            $this->quarantine->fromThrowable($run->sourceId, $run->id, $stage, $failure);
            $progress->quarantined++;

            if ($failure instanceof ParseChanged) {
                $progress->parseFailures++;
            } else {
                $progress->invalid++;
            }
        }

        $logFields = [
            'failure_category' => $failure->category()->value,
            'reason_code' => $failure->reasonCode,
            'retryable' => $failure->isRetryable(),
            'attempt' => $attempt,
        ];

        if ($failure instanceof AccessBlocked) {
            $this->complete($run, IngestionRunStatus::Blocked, $progress, $counter, $durationMilliseconds);
            $this->recordTerminalOutcome($sourceCode, $progress, accessBlocked: true, failed: false);
            $this->logger->error('ingestion.run.access_blocked', $logFields + ['status' => 'blocked']);

            return PollOutcome::finished($run->id, IngestionRunStatus::Blocked);
        }

        if ($failure instanceof PolicyBlocked && ! $failure->isRetryable()) {
            $this->complete($run, IngestionRunStatus::Blocked, $progress, $counter, $durationMilliseconds);

            if ($failure->reason->concernsOneUrl()) {
                // Counted as a failed run, so a source that keeps running into its own allowlist backs off.
                ($this->recordHealth)($sourceCode, SourceHealth::Degraded);
                $this->recordTerminalOutcome($sourceCode, $progress, accessBlocked: false, failed: true);
            }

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

                return PollOutcome::retry($run->id, $delay, $attempt);
            }
        }

        $this->complete($run, IngestionRunStatus::Failed, $progress, $counter, $durationMilliseconds);
        ($this->recordHealth)($sourceCode, SourceHealth::Degraded);
        $this->recordTerminalOutcome($sourceCode, $progress, accessBlocked: false, failed: true);
        $this->logger->error('ingestion.run.failed', $logFields + ['status' => 'failed']);

        return PollOutcome::finished($run->id, IngestionRunStatus::Failed);
    }

    /**
     * Our own policy gate has no budget left for this source right now (its
     * requests per minute, or its concurrency slot is taken by a fetch job).
     * Nothing went wrong with the source: the pages read so far are committed
     * with the cursor, so the run goes back to queued and the job is released
     * until the budget frees. The deferral is recorded on the run, so it does
     * not count as an attempt, and it records no error and changes no health.
     * The job's `retryUntil()` bounds how long a run can keep waiting.
     */
    private function deferForThrottle(IngestionRun $run, PolicyBlocked $failure, PollProgress $progress, RequestCounter $counter, int $throttleDeferrals): PollOutcome
    {
        $delay = max(self::MIN_RETRY_SECONDS, ($failure->retryAfterSeconds ?? 0) + self::THROTTLE_MARGIN_SECONDS);

        $this->runs->markQueued($run->id, $this->countsOf($progress, $counter));
        $this->runs->mergeMetrics($run->id, [self::METRIC_THROTTLE_DEFERRALS => $throttleDeferrals + 1]);
        $this->runs->holdUntil($run->id, $this->clock->now()->addSeconds($delay)->toDateTimeImmutable());
        $this->logger->info('ingestion.run.throttled', [
            'reason_code' => $failure->reasonCode,
            'retry_after_seconds' => $delay,
            'pages' => $progress->pages,
            'requests' => $progress->requestsBefore + $counter->count(),
        ]);

        return PollOutcome::deferred($run->id, $delay);
    }

    /**
     * A transient denial by our own gate, before any request was sent. A 429
     * from the site is a RateLimited failure, not a PolicyBlocked one, and
     * still counts as an attempt. A closed polling window is handled apart.
     *
     * @phpstan-assert-if-true PolicyBlocked $failure
     */
    private function isOwnThrottle(SourceFailure $failure): bool
    {
        return $failure instanceof PolicyBlocked
            && ($failure->reason === DenialReason::RateLimited || $failure->reason === DenialReason::ConcurrencyLimited);
    }

    private function throttleDeferralsOf(IngestionRun $run): int
    {
        $deferrals = $run->metrics[self::METRIC_THROTTLE_DEFERRALS] ?? 0;

        return is_int($deferrals) ? $deferrals : 0;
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
        $this->recordTerminalOutcome($sourceCode, $progress, accessBlocked: false, failed: true);
        $this->logger->error('ingestion.run.failed', $logFields + ['status' => 'failed', 'hold_seconds' => $holdSeconds]);

        return PollOutcome::finished($run->id, IngestionRunStatus::Failed);
    }

    private function recordTerminalOutcome(string $sourceCode, PollProgress $progress, bool $accessBlocked, bool $failed): void
    {
        $parseOrInvalid = $progress->invalid + $progress->parseFailures;
        $evaluated = $progress->normalized + $parseOrInvalid;

        ($this->recordRunOutcome)($sourceCode, new RunOutcomeSignal(
            accessBlocked: $accessBlocked,
            failed: $failed,
            succeeded: false,
            cancelled: false,
            discoveredCount: $progress->discovered,
            evaluatedCount: $evaluated,
            parseOrInvalidCount: $parseOrInvalid,
        ));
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
        ($this->completeRun)($run->id, $status, $this->countsOf($progress, $counter), $this->metricsOf($progress, $counter, $durationMilliseconds));
    }

    /**
     * @return array<string, scalar|null>
     */
    private function metricsOf(PollProgress $progress, RequestCounter $counter, int $durationMilliseconds): array
    {
        return $progress->metrics($durationMilliseconds, $progress->bytesBefore + $counter->bytes());
    }

    private function elapsedMilliseconds(CarbonImmutable $startedAt): int
    {
        return max(0, $this->clock->now()->getTimestampMs() - $startedAt->getTimestampMs());
    }

    private function countsOf(PollProgress $progress, RequestCounter $counter): RunCounts
    {
        return RunCounts::none()
            ->withRequests($progress->requestsBefore + $counter->count())
            ->withDiscovered($progress->discovered)
            ->withOutcomes($progress->created, $progress->changed, $progress->unchanged);
    }

    private function retryAfterSecondsOf(SourceFailure $failure): ?int
    {
        return match (true) {
            $failure instanceof RateLimited, $failure instanceof PolicyBlocked, $failure instanceof RetryableTransport => $failure->retryAfterSeconds,
            default => null,
        };
    }
}

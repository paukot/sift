<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\FetchTaskRepository;
use App\Modules\Ingestion\Application\Contracts\IngestionRunRepository;
use App\Modules\Ingestion\Application\Contracts\QuarantinedRecordRepository;
use App\Modules\Ingestion\Application\Data\FetchRequest;
use App\Modules\Ingestion\Application\Data\FetchResult;
use App\Modules\Ingestion\Application\Data\FetchTask;
use App\Modules\Ingestion\Domain\FetchTaskOutcome;
use App\Modules\Ingestion\Domain\FetchTaskState;
use App\Modules\Ingestion\Domain\QuarantineStage;
use App\Modules\Listings\Application\Data\ObservationContext;
use App\Modules\Listings\Application\RecordListingUnavailable;
use App\Modules\Listings\Domain\ListingIdentityConflict;
use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Listings\Domain\ObservationOutcome;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Application\Data\SourceIdentity;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PolicyGate;
use App\Modules\Sources\Application\RequestCounter;
use App\Modules\Sources\Application\SourceAdapterRegistry;
use App\Modules\Sources\Domain\DenialReason;
use App\Modules\Sources\Domain\Failure\AccessBlocked;
use App\Modules\Sources\Domain\Failure\FailureCategory;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Domain\Failure\ParseChanged;
use App\Modules\Sources\Domain\Failure\PolicyBlocked;
use App\Modules\Sources\Domain\Failure\RateLimited;
use App\Modules\Sources\Domain\Failure\ResponseRejected;
use App\Modules\Sources\Domain\Failure\SourceFailure;
use App\Modules\Sources\Domain\ListingUnavailable;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Shared\Clock\Clock;
use App\Shared\Observability\LogContext;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the detail page of ONE listing for a fetch task (docs/04, sections
 * 4.3 and 9). The queue job is a thin shell around it.
 *
 * Steps: the task and the effective policy are read fresh; the source-level
 * gate is checked; the task is CLAIMED (a conditional update, so a duplicate
 * delivery or a second worker finds nothing to do); the adapter fetches and
 * normalizes through the policy-bound client; CommitListing records a `detail`
 * observation (and a snapshot when the content changed); the task ends `done`.
 * When the task was the run's last open one, the run is finalised.
 *
 * Failures, by class:
 * - RetryableTransport (and any other retryable failure that is not a
 *   throttle): the task goes back to pending with a jittered backoff and ONE
 *   business attempt is counted; when `max_attempts` is reached it fails;
 * - RateLimited, and a transient policy denial (rate limit, concurrency, a
 *   closed polling window): the task goes back to pending until the hint or the
 *   next opening, the job RELEASES itself and NO attempt is counted. A job has
 *   no attempt cap (it uses `retryUntil`, see FetchListing), so waiting for a
 *   weekend costs nothing and never fails a run;
 * - AccessBlocked: the whole source stops. Every open task of the source is
 *   skipped, the owning runs end blocked and the source health becomes
 *   Incident;
 * - PolicyBlocked that does not clear by itself: same stop, run blocked (a
 *   disabled source cancels instead);
 * - ParseChanged and InvalidDomainData, and an identity conflict: the task
 *   fails (the same content would fail again) and the error is recorded
 *   (FEAT-007 turns this into quarantine);
 * - ListingUnavailable (HTTP 404 or 410, or an adapter's in-page expired
 *   state): an `unavailable` observation is written, open quarantine records
 *   of the listing are resolved, and the task is done. The listing is NOT
 *   removed here; only the lifecycle of a complete run removes listings;
 * - anything unexpected is recorded by class only and counted as a retryable
 *   attempt, so a bug cannot loop forever.
 */
final readonly class FetchListingDetail
{
    private const MIN_RELEASE_SECONDS = 5;

    /** @var list<int> Base backoff in seconds per counted attempt; each gets up to 25 percent jitter. */
    private const BACKOFF_SECONDS = [30, 120, 300];

    public function __construct(
        private FetchTaskRepository $tasks,
        private IngestionRunRepository $runs,
        private SourceRepository $sources,
        private GetEffectivePolicy $effectivePolicy,
        private PolicyGate $gate,
        private SourceAdapterRegistry $adapters,
        private CommitListing $commit,
        private RecordListingUnavailable $recordUnavailable,
        private RecordIngestionError $recordError,
        private QuarantineRecord $quarantine,
        private QuarantinedRecordRepository $quarantinedRecords,
        private FinalizeIngestionRun $finalize,
        private LogContext $logContext,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(FetchRequest $request): FetchResult
    {
        $task = $this->tasks->find($request->taskId);

        if ($task === null || ! $task->state->isOpen() || ! $task->isActivated()) {
            $this->logger->info('ingestion.fetch.duplicate_ignored', ['outcome' => 'duplicate']);

            return FetchResult::finished();
        }

        $this->logContext->add([LogContext::INGESTION_RUN_ID => $task->runId, LogContext::FETCH_TASK_ID => $task->id]);
        $now = $this->clock->now()->toDateTimeImmutable();

        if ($task->state === FetchTaskState::Running) {
            return FetchResult::finished();
        }

        if ($task->notBefore !== null && $task->notBefore > $now) {
            return FetchResult::releaseAfter($task->notBefore->getTimestamp() - $now->getTimestamp());
        }

        $source = $this->sources->identityById($task->sourceId);
        $policy = $source === null ? null : ($this->effectivePolicy)($source->code);

        if ($source === null || $policy === null) {
            $this->tasks->skip($task->id, 'no_policy', $now);
            $this->finalizeRun($task->runId);

            return FetchResult::finished();
        }

        $this->logContext->add([LogContext::SOURCE_CODE => $source->code, LogContext::SOURCE_POLICY_VERSION => $policy->version]);

        $ignoreWindow = $this->runs->findById($task->runId)?->ignoresPollingWindow() ?? false;
        $decision = $this->gate->evaluateSource($policy, $ignoreWindow);

        if ($decision->isDenied() && $decision->reason !== null) {
            return $this->handleDenied($task, $source, $decision->reason, $decision->retryAfterSeconds, (string) $decision->detail, $now);
        }

        if (! $this->adapters->has($source->code)) {
            return $this->stopSource($task, $source, FinalizeIngestionRun::STOP_POLICY_BLOCKED, 'no_adapter_registered', 'No adapter is registered for this source.');
        }

        $claimed = $this->tasks->claim($task->id, $now);

        if ($claimed === null) {
            $this->logger->info('ingestion.fetch.duplicate_ignored', ['outcome' => 'not_claimable']);

            return FetchResult::finished();
        }

        $counter = new RequestCounter;

        try {
            return $this->fetch($claimed, $source, $policy, $counter, $ignoreWindow);
        } catch (Throwable $error) {
            return $this->handleUnexpected($claimed, $error);
        } finally {
            $this->runs->incrementRequests($claimed->runId, $counter->count());
            $this->runs->incrementMetrics($claimed->runId, ['bytes_downloaded' => $counter->bytes()]);
        }
    }

    /**
     * The queue gave up on the job (timeout or an exception that escaped): the
     * task must not stay running forever.
     */
    public function failed(FetchRequest $request, Throwable $error): void
    {
        $task = $this->tasks->find($request->taskId);

        if ($task === null || ! $task->state->isOpen()) {
            return;
        }

        $this->recordError->fromUnexpected($task->runId, $error);
        $this->tasks->fail($task->id, 'job_failed', $this->clock->now()->toDateTimeImmutable());
        $this->finalizeRun($task->runId);
    }

    private function fetch(FetchTask $task, SourceIdentity $source, SourcePolicy $policy, RequestCounter $counter, bool $ignoreWindow): FetchResult
    {
        $adapter = $this->adapters->adapterFor($source->code, [], $counter, $ignoreWindow);
        $capabilities = $adapter->capabilities();
        $reference = new ListingReference($source->code, $task->externalId, $task->url, $task->hints);
        $this->logContext->add([LogContext::ADAPTER_VERSION => $capabilities->adapterVersion]);

        try {
            $acquired = $adapter->fetch($reference, $policy);
            $candidate = $adapter->normalize($acquired, new NormalizationContext(
                sourceCode: $policy->sourceCode,
                policyVersion: $policy->version,
                parserVersion: $capabilities->adapterVersion,
                normalizedAt: $this->clock->now()->toDateTimeImmutable(),
                mayKeepDescription: $policy->terms->permissions->storeDescription,
            ));
            $committed = ($this->commit)($source, $policy, $task->runId, $candidate, $acquired, ObservationKind::Detail);
        } catch (ListingUnavailable $unavailable) {
            return $this->completeUnavailable($task, $source, $unavailable);
        } catch (ListingIdentityConflict $conflict) {
            ($this->recordError)($task->runId, FailureCategory::InvalidDomainData->value, 'listing_identity_conflict', 'The canonical URL belongs to another listing of this source.', false, $task->externalId);
            $this->quarantine->fromThrowable($source->id, $task->runId, QuarantineStage::Commit, $conflict, $task->externalId, $task->url);
            $this->runs->incrementMetrics($task->runId, ['quarantined' => 1, 'invalid' => 1]);

            return $this->failTask($task, 'listing_identity_conflict');
        } catch (SourceFailure $failure) {
            return $this->handleFailure($task, $source, $failure);
        }

        $outcome = match (true) {
            $committed->replayed => FetchTaskOutcome::Replayed,
            $committed->outcome === ObservationOutcome::Created => FetchTaskOutcome::Created,
            $committed->outcome === ObservationOutcome::Changed => FetchTaskOutcome::Changed,
            default => FetchTaskOutcome::Unchanged,
        };
        $this->tasks->complete($task->id, $outcome, $acquired->httpStatus, $this->clock->now()->toDateTimeImmutable());
        $this->logger->info('ingestion.fetch.done', ['outcome' => $outcome->value, 'requests' => $counter->count()]);
        $this->finalizeRun($task->runId);

        return FetchResult::finished();
    }

    private function completeUnavailable(FetchTask $task, SourceIdentity $source, ListingUnavailable $unavailable): FetchResult
    {
        $now = $this->clock->now()->toDateTimeImmutable();

        ($this->recordUnavailable)($source->id, $task->externalId, new ObservationContext($task->runId, ObservationKind::Detail, $now, $unavailable->httpStatus));
        $this->quarantinedRecords->resolveForListing($source->id, $task->externalId, $task->runId, $now);
        $this->tasks->complete($task->id, FetchTaskOutcome::Unavailable, $unavailable->httpStatus, $now);
        $this->logger->info('ingestion.fetch.unavailable', ['http_status' => $unavailable->httpStatus]);
        $this->finalizeRun($task->runId);

        return FetchResult::finished();
    }

    private function handleFailure(FetchTask $task, SourceIdentity $source, SourceFailure $failure): FetchResult
    {
        $now = $this->clock->now()->toDateTimeImmutable();

        if ($failure instanceof AccessBlocked) {
            return $this->stopSource($task, $source, FinalizeIngestionRun::STOP_ACCESS_BLOCKED, $failure->reasonCode ?? 'access_blocked', $failure->getMessage(), $failure);
        }

        if ($failure instanceof PolicyBlocked) {
            return $this->handleDenied($task, $source, $failure->reason, $failure->retryAfterSeconds, $failure->getMessage(), $now);
        }

        if ($failure instanceof RateLimited) {
            return $this->deferTask($task, max(self::MIN_RELEASE_SECONDS, $failure->retryAfterSeconds ?? 0), $now, 'rate_limited');
        }

        $this->recordError->fromFailure($task->runId, $failure, $task->externalId);

        if ($failure instanceof ParseChanged || $failure instanceof InvalidDomainData || $failure instanceof ResponseRejected) {
            $stage = match (true) {
                $failure instanceof ParseChanged => QuarantineStage::Parse,
                $failure instanceof ResponseRejected => QuarantineStage::Fetch,
                default => QuarantineStage::Normalize,
            };
            $this->quarantine->fromThrowable($source->id, $task->runId, $stage, $failure, $task->externalId, $task->url);
            $this->runs->incrementMetrics($task->runId, [
                'quarantined' => 1,
                $failure instanceof ParseChanged ? 'parse_failures' : 'invalid' => 1,
            ]);
        }

        if (! $failure->isRetryable()) {
            return $this->failTask($task, $failure->reasonCode ?? $failure->category()->value);
        }

        return $this->retryTask($task, $failure->reasonCode ?? $failure->category()->value);
    }

    private function handleDenied(FetchTask $task, SourceIdentity $source, DenialReason $reason, ?int $retryAfter, string $detail, DateTimeImmutable $now): FetchResult
    {
        if ($reason->isTransient()) {
            return $this->deferTask($task, max(self::MIN_RELEASE_SECONDS, $retryAfter ?? 0), $now, $reason->value);
        }

        $stop = $reason === DenialReason::SourceDisabled ? FinalizeIngestionRun::STOP_CANCELLED : FinalizeIngestionRun::STOP_POLICY_BLOCKED;

        return $this->stopSource($task, $source, $stop, $reason->value, $detail);
    }

    /**
     * Put the task back for later WITHOUT counting an attempt, and release the
     * job until then. Nothing is recorded as an error and no run fails.
     */
    private function deferTask(FetchTask $task, int $seconds, DateTimeImmutable $now, string $reason): FetchResult
    {
        $this->tasks->defer($task->id, $now->modify('+'.$seconds.' seconds'), $now);
        $this->logger->info('ingestion.fetch.deferred', ['reason_code' => $reason, 'retry_after_seconds' => $seconds]);

        return FetchResult::releaseAfter($seconds);
    }

    /**
     * Count one retryable failure. The task fails when the attempts are used up.
     */
    private function retryTask(FetchTask $task, string $code): FetchResult
    {
        $now = $this->clock->now()->toDateTimeImmutable();
        $base = self::BACKOFF_SECONDS[min($task->attempts, count(self::BACKOFF_SECONDS) - 1)];
        $delay = $base + random_int(0, intdiv($base, 4));
        $attempts = $this->tasks->retryLater($task->id, $code, $now->modify('+'.$delay.' seconds'), $now);

        if ($attempts >= $task->maxAttempts) {
            $this->tasks->fail($task->id, $code, $now);
            $this->logger->error('ingestion.fetch.failed', ['reason_code' => $code, 'attempts' => $attempts]);
            $this->finalizeRun($task->runId);

            return FetchResult::finished();
        }

        $this->logger->warning('ingestion.fetch.retry_scheduled', ['reason_code' => $code, 'attempts' => $attempts, 'retry_after_seconds' => $delay]);

        return FetchResult::releaseAfter($delay);
    }

    private function failTask(FetchTask $task, string $code): FetchResult
    {
        $this->tasks->fail($task->id, $code, $this->clock->now()->toDateTimeImmutable());
        $this->logger->error('ingestion.fetch.failed', ['reason_code' => $code]);
        $this->finalizeRun($task->runId);

        return FetchResult::finished();
    }

    private function handleUnexpected(FetchTask $task, Throwable $error): FetchResult
    {
        $this->recordError->fromUnexpected($task->runId, $error);

        return $this->retryTask($task, 'unexpected_error');
    }

    /**
     * Stop the whole source: no further request may be made on its behalf.
     * Every open task of the source is skipped, whatever run owns it, and each
     * owning run ends with the stop reason.
     */
    private function stopSource(FetchTask $task, SourceIdentity $source, string $stop, string $code, string $message, ?SourceFailure $failure = null): FetchResult
    {
        $now = $this->clock->now()->toDateTimeImmutable();

        if ($failure !== null) {
            $this->recordError->fromFailure($task->runId, $failure, $task->externalId);
        } else {
            ($this->recordError)($task->runId, FailureCategory::PolicyBlocked->value, $code, $message, false, $task->externalId);
        }

        $runIds = $this->tasks->skipActiveOfSource($source->id, $stop, $now);

        foreach (array_unique([...$runIds, $task->runId]) as $runId) {
            $this->runs->mergeMetrics($runId, ['stop_reason' => $stop]);
            $this->finalizeRun($runId);
        }

        $this->logger->error('ingestion.fetch.source_stopped', ['reason_code' => $code, 'stop_reason' => $stop, 'runs' => count($runIds)]);

        return FetchResult::finished();
    }

    private function finalizeRun(string $runId): void
    {
        ($this->finalize)($runId, true);
    }
}

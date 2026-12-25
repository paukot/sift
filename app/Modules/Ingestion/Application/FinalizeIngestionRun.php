<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\FetchTaskRepository;
use App\Modules\Ingestion\Application\Contracts\IngestionRunRepository;
use App\Modules\Ingestion\Application\Contracts\SeenListingRegistry;
use App\Modules\Ingestion\Application\Data\FetchTaskSummary;
use App\Modules\Ingestion\Domain\IngestionRun;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\RunCounts;
use App\Modules\Listings\Application\ApplyListingLifecycle;
use App\Modules\Listings\Application\LifecycleThresholdsResolver;
use App\Modules\Listings\Domain\DiscoveryCompleteness;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Application\RecordSourceHealth;
use App\Modules\Sources\Application\RecordSourceRunOutcome;
use App\Modules\Sources\Domain\RunOutcomeSignal;
use App\Modules\Sources\Domain\SourceHealth;
use App\Shared\Clock\Clock;
use Illuminate\Support\Facades\DB;
use Psr\Log\LoggerInterface;

/**
 * Gives a run its final status once ALL its work is over (docs/04, sections
 * 4.4 and 4.5): the discovery pages and every fetch task the run activated.
 * It is the single place where a run ends after discovery, whoever calls it:
 * RunSourcePoll right after discovery, the last finishing FetchListing job,
 * and the scheduled safety job for runs that went quiet.
 *
 * EXACTLY ONCE. The run row is read with a lock inside one transaction and
 * only an unfinished run is finalised, so two callers that finish at the same
 * time take turns and the second finds the run final and does nothing. The
 * status update, the counters, the lifecycle and the clearing of the seen set
 * commit together.
 *
 * Not ready (returns null): the run has open tasks, or `$afterDiscovery` is
 * required and discovery has not announced itself over yet (metrics.phase =
 * fetching, set by RunSourcePoll), so a fast fetch job cannot end a run whose
 * discovery tallies are not stored yet. A closed polling window never ends a
 * run: its tasks stay pending and the run finalises in a later window.
 *
 * Status (docs/04, section 9). Failures and successes are counted over
 * discovery and tasks together: a rejected listing or a failed or skipped task
 * is a failure; a normalized listing, a done task (also an unavailable page)
 * or an in-scope listing that discovery saw and that needed no fetch is a
 * success, so one rejected new listing does not fail a run that read every
 * known listing. No failure: succeeded. Successes only: partial. No success:
 * failed. A recorded stop reason wins: access_blocked and policy_blocked end
 * the run blocked, cancelled and circuit_open (the source was paused, the
 * run's remaining tasks went back to the backlog) end it cancelled.
 *
 * Lifecycle: ApplyListingLifecycle receives `Complete` ONLY when the run
 * succeeded, its discovery was complete (metrics.discovery_complete: one pass
 * from page one to the last, no budget hit), no stop reason was recorded and
 * no later run of the source has produced evidence since. In every other case
 * it receives `Incomplete`, which changes nothing: a failed, partial,
 * truncated, blocked or cancelled run never moves a missing counter, a
 * lifecycle status or last_seen_at.
 */
final readonly class FinalizeIngestionRun
{
    public const PHASE_FETCHING = 'fetching';

    public const STOP_ACCESS_BLOCKED = 'access_blocked';

    public const STOP_POLICY_BLOCKED = 'policy_blocked';

    public const STOP_CANCELLED = 'cancelled';

    /** The circuit breaker paused the source while the run still had tasks; they went back to the backlog. */
    public const STOP_PAUSED = 'circuit_open';

    public function __construct(
        private IngestionRunRepository $runs,
        private FetchTaskRepository $tasks,
        private SeenListingRegistry $seen,
        private ApplyListingLifecycle $applyLifecycle,
        private LifecycleThresholdsResolver $thresholds,
        private SourceRepository $sources,
        private RecordSourceHealth $recordHealth,
        private RecordSourceRunOutcome $recordRunOutcome,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return IngestionRunStatus|null The final status when THIS call finalised the run.
     */
    public function __invoke(string $runId, bool $afterDiscovery = false): ?IngestionRunStatus
    {
        $finalised = DB::transaction(fn (): ?array => $this->finalise($runId, $afterDiscovery));

        if ($finalised === null) {
            return null;
        }

        [$run, $status, $stop, $lifecycleApplied, $missing, $summary, $counts] = $finalised;
        $this->afterFinal($run, $status, $stop, $summary, $counts->discovered);

        $this->logger->info('ingestion.run.finished', [
            'status' => $status->value,
            'stop_reason' => $stop,
            'lifecycle_applied' => $lifecycleApplied,
            'missing' => $missing,
        ]);

        return $status;
    }

    /**
     * @return array{0: IngestionRun, 1: IngestionRunStatus, 2: string|null, 3: bool, 4: int, 5: FetchTaskSummary, 6: RunCounts}|null
     */
    private function finalise(string $runId, bool $afterDiscovery): ?array
    {
        $run = $this->runs->lockUnfinished($runId);

        if ($run === null) {
            return null;
        }

        if ($afterDiscovery && ($run->metrics['phase'] ?? null) !== self::PHASE_FETCHING) {
            return null;
        }

        $summary = $this->tasks->summaryOf($runId);

        if ($summary->open > 0) {
            return null;
        }

        $stop = is_string($run->metrics['stop_reason'] ?? null) ? $run->metrics['stop_reason'] : null;
        $normalized = $this->integerMetric($run, 'normalized');
        $invalid = $this->integerMetric($run, 'invalid');
        $parseFailures = $this->integerMetric($run, 'parse_failures');
        $failures = $invalid + $parseFailures + $summary->failed + $summary->skipped;
        // A known listing the list page showed unchanged needs no fetch: it was read, so it counts as a success.
        $seenWithoutFetch = max(0, $run->counts->discovered - $this->integerMetric($run, 'skipped_out_of_scope') - $normalized - $invalid - $parseFailures - $summary->total());
        $successes = $normalized + $summary->done + $seenWithoutFetch;

        $status = match (true) {
            $stop === self::STOP_ACCESS_BLOCKED, $stop === self::STOP_POLICY_BLOCKED => IngestionRunStatus::Blocked,
            $stop === self::STOP_CANCELLED, $stop === self::STOP_PAUSED => IngestionRunStatus::Cancelled,
            $failures === 0 => IngestionRunStatus::Succeeded,
            $successes === 0 => IngestionRunStatus::Failed,
            default => IngestionRunStatus::Partial,
        };

        $complete = $status === IngestionRunStatus::Succeeded
            && ($run->metrics['discovery_complete'] ?? false) === true
            && ! $this->runs->hasSupersedingRun($run);
        $source = $this->sources->identityById($run->sourceId);

        $lifecycle = $this->applyLifecycle(
            $run,
            $source?->code,
            $complete ? DiscoveryCompleteness::Complete : DiscoveryCompleteness::Incomplete,
        );

        $now = $this->clock->now();
        $counts = $run->counts->plusOutcomes($summary->created, $summary->changed, $summary->unchanged)->withMissing($lifecycle[1]);
        $metrics = array_diff_key($run->metrics, ['phase' => true, 'stop_reason' => true]);
        $metrics['fetch_done'] = $summary->done;
        $metrics['fetch_failed'] = $summary->failed;
        $metrics['fetch_skipped'] = $summary->skipped;
        $metrics['fetch_unavailable'] = $summary->unavailable;
        $metrics['lifecycle_applied'] = $lifecycle[0];
        $metrics['duration_ms'] = $run->startedAt === null
            ? $this->integerMetric($run, 'duration_ms')
            : max(0, $now->getTimestampMs() - ($run->startedAt->getTimestamp() * 1000 + (int) $run->startedAt->format('v')));

        if ($stop !== null) {
            $metrics['stop_reason'] = $stop;
        }

        if (! $this->runs->finish($runId, $status, $counts, $metrics, $now->toDateTimeImmutable())) {
            return null;
        }

        $this->seen->clear($runId);

        return [$run, $status, $stop, $lifecycle[0], $lifecycle[1], $summary, $counts];
    }

    /**
     * @return array{0: bool, 1: int} Whether lifecycle ran, and how many tracked listings the run omitted.
     */
    private function applyLifecycle(IngestionRun $run, ?string $sourceCode, DiscoveryCompleteness $completeness): array
    {
        $result = ($this->applyLifecycle)(
            $run->sourceId,
            $run->id,
            $completeness === DiscoveryCompleteness::Complete ? $this->seen->externalIds($run->id) : [],
            $completeness,
            $sourceCode === null ? null : $this->thresholds->forSource($sourceCode),
        );

        return [$result->applied, $result->missing];
    }

    private function afterFinal(IngestionRun $run, IngestionRunStatus $status, ?string $stop, FetchTaskSummary $summary, int $discoveredCount): void
    {
        // An access block sets no health here: the circuit breaker, called below, judges it.
        $health = match (true) {
            $stop === self::STOP_ACCESS_BLOCKED => null,
            $status === IngestionRunStatus::Succeeded => SourceHealth::Healthy,
            $status === IngestionRunStatus::Partial, $status === IngestionRunStatus::Failed => SourceHealth::Degraded,
            default => null,
        };
        $source = $this->sources->identityById($run->sourceId);

        if ($source === null) {
            return;
        }

        if ($health !== null) {
            ($this->recordHealth)($source->code, $health);
        }

        $parseOrInvalid = $this->integerMetric($run, 'invalid') + $this->integerMetric($run, 'parse_failures');
        $evaluated = $this->integerMetric($run, 'normalized') + $summary->done + $parseOrInvalid;

        ($this->recordRunOutcome)($source->code, new RunOutcomeSignal(
            accessBlocked: $stop === self::STOP_ACCESS_BLOCKED,
            failed: $status === IngestionRunStatus::Failed,
            succeeded: $status === IngestionRunStatus::Succeeded,
            cancelled: $status === IngestionRunStatus::Cancelled || $stop === self::STOP_POLICY_BLOCKED,
            discoveredCount: $discoveredCount,
            evaluatedCount: $evaluated,
            parseOrInvalidCount: $parseOrInvalid,
        ));
    }

    private function integerMetric(IngestionRun $run, string $key): int
    {
        $value = $run->metrics[$key] ?? 0;

        return is_int($value) ? $value : 0;
    }
}

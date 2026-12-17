<?php

namespace App\Modules\Ingestion\Application;

use App\Modules\Ingestion\Application\Contracts\DispatchesFetchTasks;
use App\Modules\Ingestion\Application\Contracts\FetchDispatcher;
use App\Modules\Ingestion\Application\Contracts\FetchTaskRepository;
use App\Modules\Ingestion\Application\Data\DiscoveredReferences;
use App\Modules\Ingestion\Application\Data\FetchBudget;
use App\Modules\Ingestion\Application\Data\FetchRequest;
use App\Modules\Ingestion\Application\Data\NewFetchTask;
use App\Modules\Listings\Application\Data\TrackedListing;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Shared\Clock\Clock;
use App\Shared\Observability\LogContext;
use DateTimeImmutable;
use Exception;
use Psr\Log\LoggerInterface;

/**
 * Turns the references of a detail-fetching source into fetch tasks (docs/04,
 * section 4.3) in two steps, so a run's fetch work is bounded and a backlog
 * survives it.
 *
 * plan(), inside each discovery page's transaction, decides which in-scope
 * references NEED a detail fetch and stores them as BACKLOG entries:
 * - an untracked listing needs one (priority NEW);
 * - a tracked listing whose `list_fingerprint` hint differs from the one
 *   stored at its last detail fetch needs one at once (priority CHANGED),
 *   whatever its age. Adapters fold their version into the fingerprint, so
 *   this covers both changed list-page data and a newer adapter (which reads
 *   more, such as a description) meeting listings committed before it; a
 *   listing that never stored a fingerprint counts as changed;
 * - any other tracked listing needs one only when its last detail fetch is older than
 *   the budget's recheck interval. A hint `lastmod` newer than the last fetch
 *   raises the priority of such a recheck but is NOT a trigger by itself,
 *   because boards bump lastmod on thousands of offers per day.
 * A listing that is out of scope never reaches this class (DiscoverSource
 * filters it), so a removed and out-of-scope listing gets no task either.
 * Storing the same reference again refreshes its backlog entry instead of
 * adding a second task.
 *
 * dispatchPlanned(), after all page transactions committed, ACTIVATES the
 * most important backlog entries for this run, at most `maxFetchesPerRun`
 * (priority first, then the oldest check, then the oldest entry, so leftovers
 * of earlier runs are served first within a priority) and queues one job per
 * activated task. Each task gets its own not-before time, 60 / rate seconds
 * after the previous one including tasks of earlier runs that are still
 * waiting, so a source never has more due work than it may request per
 * minute. Entries beyond the budget stay in the backlog for the next run.
 * The policy gate's rate limit and concurrency slot stay the authority.
 */
final readonly class PlanFetchTasks implements DispatchesFetchTasks
{
    public const PRIORITY_NEW = 100;

    public const PRIORITY_CHANGED = 50;

    public const PRIORITY_RECHECK = 10;

    public function __construct(
        private FetchTaskRepository $tasks,
        private FetchDispatcher $dispatcher,
        private LogContext $logContext,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    public function plan(DiscoveredReferences $page): void
    {
        $now = $this->clock->now()->toDateTimeImmutable();
        $recheckBefore = $now->modify('-'.$page->budget->recheckAfterDays.' days');

        foreach ($page->references as $reference) {
            $tracked = $page->tracked[$reference->externalId] ?? null;
            $priority = $this->priorityOf($reference, $tracked, $recheckBefore);

            if ($priority === null) {
                continue;
            }

            $this->tasks->schedule(new NewFetchTask(
                sourceId: $page->sourceId,
                runId: $page->runId,
                externalId: $reference->externalId,
                url: $reference->url,
                priority: $priority,
                maxAttempts: $page->budget->maxAttempts,
                hints: $reference->hints,
                lastCheckedAt: $tracked?->lastDetailFetchedAt,
            ), $now);
        }
    }

    public function dispatchPlanned(string $runId, string $sourceId, FetchBudget $budget): void
    {
        $now = $this->clock->now()->toDateTimeImmutable();
        $entries = $this->tasks->backlog($sourceId, $budget->maxFetchesPerRun);

        if ($entries === []) {
            return;
        }

        $alreadyWaiting = $this->tasks->countActive($sourceId);
        $spacing = $budget->spacingSeconds();
        $notBefore = [];

        foreach ($entries as $position => $entry) {
            $notBefore[$entry->id] = $now->modify('+'.(($alreadyWaiting + $position) * $spacing).' seconds');
        }

        $this->tasks->activate($runId, $notBefore, $now);

        $correlationId = $this->logContext->ensureCorrelationId()->value;

        foreach ($notBefore as $taskId => $due) {
            $this->dispatcher->dispatch(new FetchRequest($taskId, $runId, $correlationId), max(0, $due->getTimestamp() - $now->getTimestamp()));
        }

        $this->tasks->markDispatched(array_map(strval(...), array_keys($notBefore)), $now);
        $this->logger->info('ingestion.fetch.activated', ['activated' => count($notBefore), 'already_waiting' => $alreadyWaiting, 'spacing_seconds' => $spacing]);
    }

    private function priorityOf(ListingReference $reference, ?TrackedListing $tracked, DateTimeImmutable $recheckBefore): ?int
    {
        if ($tracked === null) {
            return self::PRIORITY_NEW;
        }

        $fingerprint = $reference->hints['list_fingerprint'] ?? null;

        if (is_string($fingerprint) && $fingerprint !== $tracked->listFingerprint) {
            return self::PRIORITY_CHANGED;
        }

        $lastFetched = $tracked->lastDetailFetchedAt;

        if ($lastFetched !== null && $lastFetched > $recheckBefore) {
            return null;
        }

        $modified = $this->hintsLastModified($reference);

        return $modified !== null && ($lastFetched === null || $modified > $lastFetched) ? self::PRIORITY_CHANGED : self::PRIORITY_RECHECK;
    }

    private function hintsLastModified(ListingReference $reference): ?DateTimeImmutable
    {
        $value = $reference->hints['lastmod'] ?? null;

        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            return null;
        }
    }
}

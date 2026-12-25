<?php

namespace App\Modules\Ingestion\Application\Contracts;

use App\Modules\Ingestion\Application\Data\FetchTask;
use App\Modules\Ingestion\Application\Data\FetchTaskSummary;
use App\Modules\Ingestion\Application\Data\NewFetchTask;
use App\Modules\Ingestion\Domain\FetchTaskOutcome;
use DateTimeImmutable;

/**
 * Persistence of the detail-fetch backlog (table ingestion_fetch_tasks).
 *
 * A task is a BACKLOG entry until a run activates it. Activated tasks belong
 * to the activating run, which stays open until all of them are final.
 * Every state change is a conditional update, so two workers racing for the
 * same task cannot both win.
 */
interface FetchTaskRepository
{
    /**
     * Store a reference that needs a detail fetch. An existing backlog entry
     * of the same (source, external id) is refreshed and handed to the given
     * run; an already activated or running task is left alone. At most one
     * open task exists per (source, external id).
     */
    public function schedule(NewFetchTask $task, DateTimeImmutable $now): void;

    public function find(string $taskId): ?FetchTask;

    /**
     * Activated tasks of the source that are still open (pending or running).
     */
    public function countActive(string $sourceId): int;

    /**
     * The most important backlog entries of a source: priority first, then
     * the oldest last check (never fetched first), then the oldest entry.
     *
     * @return list<FetchTask>
     */
    public function backlog(string $sourceId, int $limit): array;

    /**
     * Activate backlog entries for a run, each with its own not-before time.
     *
     * @param  array<string, DateTimeImmutable>  $notBeforeByTaskId
     */
    public function activate(string $runId, array $notBeforeByTaskId, DateTimeImmutable $now): void;

    /**
     * @param  list<string>  $taskIds
     */
    public function markDispatched(array $taskIds, DateTimeImmutable $at): void;

    /**
     * Atomically move an activated, due, pending task to running. Null when it
     * is not claimable (final, running elsewhere, not due yet, a backlog entry).
     */
    public function claim(string $taskId, DateTimeImmutable $now): ?FetchTask;

    public function complete(string $taskId, FetchTaskOutcome $outcome, ?int $httpStatus, DateTimeImmutable $now): void;

    public function fail(string $taskId, string $errorCode, DateTimeImmutable $now): void;

    public function skip(string $taskId, string $reason, DateTimeImmutable $now): void;

    /**
     * Put a running task back to pending for later WITHOUT counting an attempt.
     */
    public function defer(string $taskId, DateTimeImmutable $notBefore, DateTimeImmutable $now): void;

    /**
     * Put a running task back to pending for later and count one failed
     * attempt. The task is NOT failed here; the caller compares the returned
     * attempt count with the task's limit.
     */
    public function retryLater(string $taskId, string $errorCode, DateTimeImmutable $notBefore, DateTimeImmutable $now): int;

    /**
     * How many pending activated tasks of the same source sort before this one,
     * used to space deferred tasks apart.
     */
    public function rankOf(FetchTask $task): int;

    public function summaryOf(string $runId): FetchTaskSummary;

    /**
     * Skip every open activated task of the source, whatever run owns it.
     *
     * @return list<string> Ids of the runs that owned at least one skipped task.
     */
    public function skipActiveOfSource(string $sourceId, string $reason, DateTimeImmutable $now): array;

    /**
     * The reverse of activate(): every open activated task of the source,
     * whatever run owns it, becomes a backlog entry again and keeps its
     * priority, relevance and attempts. Used when the source is paused, so the
     * next run that may fetch again picks the same work up. A queued job of
     * such a task finds it not activated and does nothing.
     *
     * @return list<string> Ids of the runs that owned at least one returned task.
     */
    public function returnActiveToBacklog(string $sourceId, DateTimeImmutable $now): array;

    public function skipActiveOfRun(string $runId, string $reason, DateTimeImmutable $now): int;

    /**
     * Pending activated tasks that are due and have not been dispatched since
     * `$dispatchedBefore` (or never), oldest due first.
     *
     * @return list<FetchTask>
     */
    public function dispatchable(string $sourceId, DateTimeImmutable $now, DateTimeImmutable $dispatchedBefore, int $limit): array;

    /**
     * Running tasks nobody has touched since `$touchedBefore` belong to a lost
     * worker: they go back to pending with one more attempt, or fail when the
     * attempts are used up.
     *
     * @return int Tasks that were reset or failed.
     */
    public function releaseStaleRunning(DateTimeImmutable $touchedBefore, DateTimeImmutable $now): int;

    /**
     * @return list<string> Ids of the sources that have activated open tasks.
     */
    public function sourceIdsWithActiveTasks(): array;

    /**
     * The latest time anything happened to a task of the run.
     */
    public function lastActivityAt(string $runId): ?DateTimeImmutable;
}

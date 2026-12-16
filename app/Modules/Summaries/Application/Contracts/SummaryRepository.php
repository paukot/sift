<?php

namespace App\Modules\Summaries\Application\Contracts;

use App\Modules\Summaries\Application\Data\NewSummaryJob;
use App\Modules\Summaries\Application\Data\StoredSummary;
use App\Modules\Summaries\Application\Data\SummaryJob;
use App\Modules\Summaries\Application\Data\SummaryResult;
use DateTimeImmutable;

/**
 * Durable summary work items and their validated output. PostgreSQL is the
 * only owner of this state; the queue only carries job ids.
 */
interface SummaryRepository
{
    /**
     * The work item for this snapshot and cache key, created as pending when
     * none exists.
     */
    public function findOrCreate(NewSummaryJob $job): SummaryJob;

    /**
     * Deletes the work items, and so the output, of these snapshots.
     *
     * @param  list<string>  $snapshotIds
     */
    public function deleteForSnapshots(array $snapshotIds): int;

    public function find(string $jobId): ?SummaryJob;

    /**
     * Moves a due pending job to running and counts the attempt. Null when the
     * job is not pending or not due, so a duplicate delivery does nothing.
     */
    public function claim(string $jobId): ?SummaryJob;

    /**
     * Puts a failed job back to pending with a fresh attempt count.
     */
    public function reopen(string $jobId): void;

    public function retryLater(string $jobId, string $errorCode, DateTimeImmutable $notBefore, bool $countAttempt = true): void;

    public function fail(string $jobId, string $errorCode): void;

    public function delete(string $jobId): void;

    /**
     * Stores validated output and marks the job succeeded, in one transaction.
     *
     * @param  array<string, mixed>  $output
     */
    public function succeed(string $jobId, array $output, SummaryResult $result, int $costMicroUsd): void;

    /**
     * Completes a job from an earlier valid summary with the same cache key,
     * without a provider call. False when there is none.
     */
    public function succeedFromCache(string $jobId, string $cacheKey): bool;

    /**
     * The current, not invalidated summary of each snapshot that has one.
     *
     * @param  list<string>  $snapshotIds
     * @return array<string, StoredSummary> by snapshot id
     */
    public function summariesForSnapshots(array $snapshotIds): array;

    /**
     * The newest work item of each snapshot that has one.
     *
     * @param  list<string>  $snapshotIds
     * @return array<string, SummaryJob> by snapshot id
     */
    public function jobsForSnapshots(array $snapshotIds): array;

    /**
     * Marks the summaries of a replaced snapshot as no longer current and drops
     * its unfinished work.
     */
    public function invalidateSnapshot(string $snapshotId, string $reason): void;

    /**
     * Removes every job and summary derived from a source's listings.
     *
     * @return int the number of jobs removed
     */
    public function deleteForSource(string $sourceId): int;

    /**
     * Ids of the sources that have at least one stored job.
     *
     * @return list<string>
     */
    public function sourceIdsWithJobs(): array;

    /**
     * Returns jobs stuck in running since before the given time to pending.
     */
    public function releaseStale(DateTimeImmutable $startedBefore): int;

    /**
     * @return list<string> ids of pending jobs that are due, oldest first
     */
    public function duePendingIds(int $limit): array;

    /**
     * @return array<string, int> number of jobs by `status` or `status:error_code`
     */
    public function counts(): array;
}

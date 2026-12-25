<?php

namespace App\Modules\Workflow\Application\Contracts;

use App\Modules\Workflow\Domain\JobState;
use App\Modules\Workflow\Domain\JobStateChange;
use App\Modules\Workflow\Domain\JobStatus;
use DateTimeImmutable;

/**
 * Persistence of the private job state and its immutable timeline. Every method
 * is scoped by user, so one user's state is never reachable through another's.
 */
interface JobStateRepository
{
    public function find(string $userId, string $clusterId): ?JobState;

    /**
     * Reads the state and takes a row lock until the surrounding transaction
     * ends, or returns null when the vacancy has no stored state yet.
     */
    public function lock(string $userId, string $clusterId): ?JobState;

    /**
     * Stores an untouched state unless one exists, and returns the stored one
     * locked. Serialised per user and vacancy, so two concurrent first changes
     * create one row.
     */
    public function create(string $userId, string $clusterId, DateTimeImmutable $at): JobState;

    public function save(JobState $state): void;

    public function record(JobStateChange $change): void;

    /**
     * The timeline of one vacancy, newest first.
     *
     * @return list<JobStateChange>
     */
    public function history(string $userId, string $clusterId): array;

    /**
     * The status the vacancy had before it last entered the given one, or null
     * when it never did.
     */
    public function statusBeforeLastEntryInto(string $userId, string $clusterId, JobStatus $status): ?JobStatus;

    /**
     * @return list<JobState> in cluster id order
     */
    public function allOfUser(string $userId): array;

    /**
     * Vacancies with a follow-up date up to and including the given day, leaving
     * out the ones where it is no longer of use (JobStatus::withoutFollowUp).
     *
     * @return list<JobState> earliest date first
     */
    public function followUpsUntil(string $userId, DateTimeImmutable $day): array;

    /**
     * @return array<string, int> number of vacancies by status value
     */
    public function countByStatus(string $userId): array;

    /**
     * @param  list<JobStatus>  $statuses
     * @return list<JobState> in cluster id order
     */
    public function inStatuses(string $userId, array $statuses): array;

    /**
     * @param  list<string>  $clusterIds
     * @return array<string, JobState> by cluster id, only for the vacancies with a stored state
     */
    public function ofClusters(string $userId, array $clusterIds): array;

    /**
     * @param  list<string>  $clusterIds
     * @return array<string, DateTimeImmutable> when the status last changed, by cluster id
     */
    public function lastChangedAt(string $userId, array $clusterIds): array;

    /**
     * @return list<JobStateChange> oldest first
     */
    public function allChangesOfUser(string $userId): array;

    /**
     * The timeline across a cluster and any clusters absorbed into it, newest first.
     *
     * @param  list<string>  $clusterIds
     * @return list<JobStateChange>
     */
    public function historyForClusters(string $userId, array $clusterIds): array;

    /**
     * @param  list<string>  $clusterIds
     */
    public function statusBeforeLastEntryIntoForClusters(string $userId, array $clusterIds, JobStatus $status): ?JobStatus;

    /**
     * Distinct user ids that have state, notes or tags on any of the clusters.
     *
     * @param  list<string>  $clusterIds
     * @return list<string>
     */
    public function usersTouchingClusters(array $clusterIds): array;

    /**
     * Returns the preferred survivor between two clusters based on user
     * workflow state (D2): if only one has state, it wins; if both do, the
     * one with the more recent user event/state update wins; else null.
     */
    public function preferredSurvivorBetween(string $clusterA, string $clusterB): ?string;

    public function insertState(JobState $state): void;

    public function deleteState(string $userId, string $clusterId): void;
}

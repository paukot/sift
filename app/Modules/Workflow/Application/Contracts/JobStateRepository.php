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
     * @return list<JobStateChange> oldest first
     */
    public function allChangesOfUser(string $userId): array;
}

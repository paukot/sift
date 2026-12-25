<?php

namespace App\Modules\Workflow\Infrastructure\Persistence;

use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Modules\Workflow\Application\Contracts\JobStatusReader;
use App\Modules\Workflow\Domain\ChangeOrigin;
use App\Modules\Workflow\Domain\JobState;
use App\Modules\Workflow\Domain\JobStateChange;
use App\Modules\Workflow\Domain\JobStatus;
use App\Modules\Workflow\Infrastructure\Models\UserJobStateEventRecord;
use App\Modules\Workflow\Infrastructure\Models\UserJobStateRecord;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

final class EloquentJobStateRepository implements JobStateRepository, JobStatusReader
{
    public function find(string $userId, string $clusterId): ?JobState
    {
        $record = UserJobStateRecord::query()->where('user_id', $userId)->where('cluster_id', $clusterId)->first();

        return $record === null ? null : $this->state($record);
    }

    public function followUpsUntil(string $userId, DateTimeImmutable $day): array
    {
        return array_values(UserJobStateRecord::query()
            ->where('user_id', $userId)
            ->whereNotNull('follow_up_on')
            ->where('follow_up_on', '<=', $day->format('Y-m-d'))
            ->whereNotIn('status', JobStatus::withoutFollowUp())
            ->orderBy('follow_up_on')
            ->orderBy('cluster_id')
            ->get()
            ->map(fn (UserJobStateRecord $record): JobState => $this->state($record))
            ->all());
    }

    public function countByStatus(string $userId): array
    {
        $counts = [];

        foreach (DB::table('user_job_states')->where('user_id', $userId)->groupBy('status')->selectRaw('status, count(*) as total')->get() as $row) {
            $counts[(string) $row->status] = (int) $row->total;
        }

        return $counts;
    }

    public function inStatuses(string $userId, array $statuses): array
    {
        return array_values(UserJobStateRecord::query()
            ->where('user_id', $userId)
            ->whereIn('status', array_map(static fn (JobStatus $status): string => $status->value, $statuses))
            ->orderBy('cluster_id')
            ->get()
            ->map(fn (UserJobStateRecord $record): JobState => $this->state($record))
            ->all());
    }

    public function lastChangedAt(string $userId, array $clusterIds): array
    {
        $changes = UserJobStateEventRecord::query()
            ->where('user_id', $userId)
            ->whereIn('cluster_id', $clusterIds)
            ->orderBy('sequence')
            ->get(['cluster_id', 'occurred_at']);
        $latest = [];

        foreach ($changes as $change) {
            $latest[$change->cluster_id] = $change->occurred_at;
        }

        return $latest;
    }

    public function ofClusters(string $userId, array $clusterIds): array
    {
        $states = [];

        foreach (UserJobStateRecord::query()->where('user_id', $userId)->whereIn('cluster_id', $clusterIds)->get() as $record) {
            $states[$record->cluster_id] = $this->state($record);
        }

        return $states;
    }

    public function lock(string $userId, string $clusterId): ?JobState
    {
        $record = UserJobStateRecord::query()->where('user_id', $userId)->where('cluster_id', $clusterId)->lockForUpdate()->first();

        return $record === null ? null : $this->state($record);
    }

    public function create(string $userId, string $clusterId, DateTimeImmutable $at): JobState
    {
        $untouched = JobState::untouched((string) Str::uuid7(), $userId, $clusterId, $at);

        DB::table('user_job_states')->insertOrIgnore([
            'id' => $untouched->id,
            'user_id' => $userId,
            'cluster_id' => $clusterId,
            'status' => $untouched->status->value,
            'created_at' => $this->time($at),
            'updated_at' => $this->time($at),
        ]);

        return $this->lock($userId, $clusterId) ?? throw new LogicException("The state of cluster {$clusterId} could not be created.");
    }

    public function save(JobState $state): void
    {
        UserJobStateRecord::query()
            ->where('user_id', $state->userId)
            ->where('cluster_id', $state->clusterId)
            ->update([
                'status' => $state->status->value,
                'applied_listing_id' => $state->appliedListingId,
                'saved_at' => $this->time($state->savedAt),
                'applied_at' => $this->time($state->appliedAt),
                'dismissed_at' => $this->time($state->dismissedAt),
                'archived_at' => $this->time($state->archivedAt),
                'follow_up_on' => $state->followUpOn?->format('Y-m-d'),
                'next_action' => $state->nextAction,
                'cv_id' => $state->cvId,
                'updated_at' => $this->time($state->updatedAt),
            ]);
    }

    public function record(JobStateChange $change): void
    {
        UserJobStateEventRecord::query()->insert([
            'id' => $change->id,
            'user_id' => $change->userId,
            'cluster_id' => $change->clusterId,
            'old_status' => $change->from->value,
            'new_status' => $change->to->value,
            'origin' => $change->origin->value,
            'reason' => $change->reason,
            'occurred_at' => $this->time($change->occurredAt),
        ]);
    }

    public function history(string $userId, string $clusterId): array
    {
        return $this->changes(
            UserJobStateEventRecord::query()->where('user_id', $userId)->where('cluster_id', $clusterId)->orderByDesc('sequence')->get(),
        );
    }

    public function statusBeforeLastEntryInto(string $userId, string $clusterId, JobStatus $status): ?JobStatus
    {
        $old = UserJobStateEventRecord::query()
            ->where('user_id', $userId)
            ->where('cluster_id', $clusterId)
            ->where('new_status', $status->value)
            ->orderByDesc('sequence')
            ->value('old_status');

        return is_string($old) ? JobStatus::tryFrom($old) : null;
    }

    public function allOfUser(string $userId): array
    {
        return array_values(UserJobStateRecord::query()
            ->where('user_id', $userId)
            ->orderBy('cluster_id')
            ->get()
            ->map(fn (UserJobStateRecord $record): JobState => $this->state($record))
            ->all());
    }

    public function allChangesOfUser(string $userId): array
    {
        return $this->changes(UserJobStateEventRecord::query()->where('user_id', $userId)->orderBy('sequence')->get());
    }

    public function historyForClusters(string $userId, array $clusterIds): array
    {
        if ($clusterIds === []) {
            return [];
        }

        return $this->changes(
            UserJobStateEventRecord::query()
                ->where('user_id', $userId)
                ->whereIn('cluster_id', $clusterIds)
                ->orderByDesc('occurred_at')
                ->orderByDesc('sequence')
                ->get(),
        );
    }

    public function statusBeforeLastEntryIntoForClusters(string $userId, array $clusterIds, JobStatus $status): ?JobStatus
    {
        if ($clusterIds === []) {
            return null;
        }

        $old = UserJobStateEventRecord::query()
            ->where('user_id', $userId)
            ->whereIn('cluster_id', $clusterIds)
            ->where('new_status', $status->value)
            ->orderByDesc('occurred_at')
            ->orderByDesc('sequence')
            ->value('old_status');

        return is_string($old) ? JobStatus::tryFrom($old) : null;
    }

    public function usersTouchingClusters(array $clusterIds): array
    {
        if ($clusterIds === []) {
            return [];
        }

        $userIds = [];

        foreach (['user_job_states', 'user_job_notes', 'user_job_tags'] as $table) {
            foreach (DB::table($table)->whereIn('cluster_id', $clusterIds)->distinct()->pluck('user_id') as $uid) {
                $userIds[(string) $uid] = true;
            }
        }

        $list = array_keys($userIds);
        sort($list);

        return $list;
    }

    public function preferredSurvivorBetween(string $clusterA, string $clusterB): ?string
    {
        $hasA = $this->clusterHasOwnerState($clusterA);
        $hasB = $this->clusterHasOwnerState($clusterB);

        if ($hasA && ! $hasB) {
            return $clusterA;
        }

        if ($hasB && ! $hasA) {
            return $clusterB;
        }

        if (! $hasA) {
            return null;
        }

        $eventA = UserJobStateEventRecord::query()
            ->where('cluster_id', $clusterA)
            ->orderByDesc('occurred_at')
            ->orderByDesc('sequence')
            ->first(['occurred_at', 'sequence']);
        $eventB = UserJobStateEventRecord::query()
            ->where('cluster_id', $clusterB)
            ->orderByDesc('occurred_at')
            ->orderByDesc('sequence')
            ->first(['occurred_at', 'sequence']);

        $timeA = $eventA !== null ? $eventA->occurred_at : UserJobStateRecord::query()->where('cluster_id', $clusterA)->max('updated_at');
        $timeB = $eventB !== null ? $eventB->occurred_at : UserJobStateRecord::query()->where('cluster_id', $clusterB)->max('updated_at');

        if ($timeA !== null && $timeB !== null && $timeA != $timeB) {
            return $timeA > $timeB ? $clusterA : $clusterB;
        }

        $seqA = $eventA !== null ? (int) $eventA->getAttribute('sequence') : 0;
        $seqB = $eventB !== null ? (int) $eventB->getAttribute('sequence') : 0;

        if ($seqA !== $seqB) {
            return $seqA > $seqB ? $clusterA : $clusterB;
        }

        return strcmp($clusterA, $clusterB) <= 0 ? $clusterA : $clusterB;
    }

    public function insertState(JobState $state): void
    {
        DB::table('user_job_states')->insert([
            'id' => $state->id,
            'user_id' => $state->userId,
            'cluster_id' => $state->clusterId,
            'status' => $state->status->value,
            'applied_listing_id' => $state->appliedListingId,
            'saved_at' => $this->time($state->savedAt),
            'applied_at' => $this->time($state->appliedAt),
            'dismissed_at' => $this->time($state->dismissedAt),
            'archived_at' => $this->time($state->archivedAt),
            'follow_up_on' => $state->followUpOn?->format('Y-m-d'),
            'next_action' => $state->nextAction,
            'cv_id' => $state->cvId,
            'created_at' => $this->time($state->createdAt),
            'updated_at' => $this->time($state->updatedAt),
        ]);
    }

    public function deleteState(string $userId, string $clusterId): void
    {
        UserJobStateRecord::query()
            ->where('user_id', $userId)
            ->where('cluster_id', $clusterId)
            ->delete();
    }

    private function clusterHasOwnerState(string $clusterId): bool
    {
        return UserJobStateRecord::query()->where('cluster_id', $clusterId)->exists()
            || DB::table('user_job_notes')->where('cluster_id', $clusterId)->exists()
            || DB::table('user_job_tags')->where('cluster_id', $clusterId)->exists();
    }

    public function statusesOfCluster(string $clusterId): array
    {
        $statuses = [];

        foreach (UserJobStateRecord::query()->where('cluster_id', $clusterId)->get(['user_id', 'status']) as $record) {
            $statuses[$record->user_id] = $record->status;
        }

        return $statuses;
    }

    /**
     * @param  Collection<int, UserJobStateEventRecord>  $records
     * @return list<JobStateChange>
     */
    private function changes(Collection $records): array
    {
        return array_values($records->map(static fn (UserJobStateEventRecord $record): JobStateChange => new JobStateChange(
            id: $record->id,
            userId: $record->user_id,
            clusterId: $record->cluster_id,
            from: JobStatus::from($record->old_status),
            to: JobStatus::from($record->new_status),
            origin: ChangeOrigin::from($record->origin),
            reason: $record->reason,
            occurredAt: $record->occurred_at,
        ))->all());
    }

    private function state(UserJobStateRecord $record): JobState
    {
        return new JobState(
            id: $record->id,
            userId: $record->user_id,
            clusterId: $record->cluster_id,
            status: JobStatus::from($record->status),
            appliedListingId: $record->applied_listing_id,
            savedAt: $record->saved_at,
            appliedAt: $record->applied_at,
            dismissedAt: $record->dismissed_at,
            archivedAt: $record->archived_at,
            followUpOn: $record->follow_up_on,
            nextAction: $record->next_action,
            createdAt: $record->created_at,
            updatedAt: $record->updated_at,
            cvId: $record->cv_id,
        );
    }

    private function time(?DateTimeImmutable $time): ?string
    {
        return $time?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.uP');
    }
}

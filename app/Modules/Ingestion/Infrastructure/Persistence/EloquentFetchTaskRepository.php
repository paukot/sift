<?php

namespace App\Modules\Ingestion\Infrastructure\Persistence;

use App\Modules\Ingestion\Application\Contracts\FetchTaskRepository;
use App\Modules\Ingestion\Application\Data\FetchTask;
use App\Modules\Ingestion\Application\Data\FetchTaskSummary;
use App\Modules\Ingestion\Application\Data\NewFetchTask;
use App\Modules\Ingestion\Domain\FetchTaskOutcome;
use App\Modules\Ingestion\Domain\FetchTaskState;
use App\Modules\Ingestion\Infrastructure\Models\FetchTaskRecord;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EloquentFetchTaskRepository implements FetchTaskRepository
{
    public function schedule(NewFetchTask $task, DateTimeImmutable $now): void
    {
        $refreshed = DB::update(
            "UPDATE ingestion_fetch_tasks SET ingestion_run_id = ?, url = ?, hints = ?::jsonb, priority = GREATEST(priority, ?), relevance = ?, source_lastmod = ?, last_checked_at = ?, updated_at = ?
             WHERE source_id = ? AND external_id = ? AND state = 'pending' AND activated_at IS NULL",
            [$task->runId, $task->url, json_encode($task->hints, JSON_THROW_ON_ERROR), $task->priority, $task->relevance, $task->sourceLastmod, $task->lastCheckedAt, $now, $task->sourceId, $task->externalId],
        );

        if ($refreshed > 0) {
            return;
        }

        // The partial unique index decides when an activated or running task of
        // the same reference exists: the insert is then ignored, which is right,
        // because that task already covers the reference.
        FetchTaskRecord::query()->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'source_id' => $task->sourceId,
            'ingestion_run_id' => $task->runId,
            'external_id' => $task->externalId,
            'url' => $task->url,
            'state' => FetchTaskState::Pending->value,
            'priority' => $task->priority,
            'relevance' => $task->relevance,
            'source_lastmod' => $task->sourceLastmod,
            'attempts' => 0,
            'max_attempts' => $task->maxAttempts,
            'hints' => json_encode($task->hints, JSON_THROW_ON_ERROR),
            'last_checked_at' => $task->lastCheckedAt,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function find(string $taskId): ?FetchTask
    {
        $record = FetchTaskRecord::query()->find($taskId);

        return $record === null ? null : $this->toDomain($record);
    }

    public function countActive(string $sourceId): int
    {
        return $this->activeOpen()->where('source_id', $sourceId)->count();
    }

    public function backlog(string $sourceId, int $limit): array
    {
        return array_values($this->backlogEntries()
            ->where('source_id', $sourceId)
            ->orderByDesc('priority')
            ->orderByDesc('relevance')
            ->orderByRaw('source_lastmod DESC NULLS LAST')
            ->orderByRaw('last_checked_at ASC NULLS FIRST')
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(max(0, $limit))
            ->get()
            ->map(fn (FetchTaskRecord $record): FetchTask => $this->toDomain($record))
            ->all());
    }

    public function activate(string $runId, array $notBeforeByTaskId, DateTimeImmutable $now): void
    {
        foreach ($notBeforeByTaskId as $taskId => $notBefore) {
            $this->backlogEntries()->whereKey($taskId)->update([
                'ingestion_run_id' => $runId,
                'activated_at' => $now,
                'not_before' => $notBefore,
                'updated_at' => $now,
            ]);
        }
    }

    public function markDispatched(array $taskIds, DateTimeImmutable $at): void
    {
        if ($taskIds === []) {
            return;
        }

        // Update via query builder directly so Eloquent does not advance updated_at
        // when re-queuing tasks; updated_at tracks worker/task activity for stall detection.
        DB::table('ingestion_fetch_tasks')->whereIn('id', $taskIds)->update(['dispatched_at' => $at]);
    }

    public function claim(string $taskId, DateTimeImmutable $now): ?FetchTask
    {
        $claimed = FetchTaskRecord::query()
            ->whereKey($taskId)
            ->where('state', FetchTaskState::Pending->value)
            ->whereNotNull('activated_at')
            ->where(fn (Builder $query) => $query->whereNull('not_before')->orWhere('not_before', '<=', $now))
            ->update(['state' => FetchTaskState::Running->value, 'updated_at' => $now]);

        return $claimed === 1 ? $this->find($taskId) : null;
    }

    public function complete(string $taskId, FetchTaskOutcome $outcome, ?int $httpStatus, DateTimeImmutable $now): void
    {
        $this->open()->whereKey($taskId)->update([
            'state' => FetchTaskState::Done->value,
            'outcome' => $outcome->value,
            'http_status' => $httpStatus,
            'last_error_code' => null,
            'finished_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function fail(string $taskId, string $errorCode, DateTimeImmutable $now): void
    {
        $this->open()->whereKey($taskId)->update([
            'state' => FetchTaskState::Failed->value,
            'last_error_code' => mb_substr($errorCode, 0, 64),
            'finished_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function skip(string $taskId, string $reason, DateTimeImmutable $now): void
    {
        $this->open()->whereKey($taskId)->update([
            'state' => FetchTaskState::Skipped->value,
            'last_error_code' => mb_substr($reason, 0, 64),
            'finished_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function defer(string $taskId, DateTimeImmutable $notBefore, DateTimeImmutable $now): void
    {
        FetchTaskRecord::query()
            ->whereKey($taskId)
            ->where('state', FetchTaskState::Running->value)
            ->update([
                'state' => FetchTaskState::Pending->value,
                'not_before' => $notBefore,
                'dispatched_at' => $now,
                'updated_at' => $now,
            ]);
    }

    public function retryLater(string $taskId, string $errorCode, DateTimeImmutable $notBefore, DateTimeImmutable $now): int
    {
        FetchTaskRecord::query()
            ->whereKey($taskId)
            ->where('state', FetchTaskState::Running->value)
            ->update([
                'state' => FetchTaskState::Pending->value,
                'attempts' => DB::raw('attempts + 1'),
                'last_error_code' => mb_substr($errorCode, 0, 64),
                'not_before' => $notBefore,
                'dispatched_at' => $now,
                'updated_at' => $now,
            ]);

        return (int) FetchTaskRecord::query()->whereKey($taskId)->value('attempts');
    }

    public function rankOf(FetchTask $task): int
    {
        return FetchTaskRecord::query()
            ->where('source_id', $task->sourceId)
            ->where('state', FetchTaskState::Pending->value)
            ->whereNotNull('activated_at')
            ->where(function (Builder $query) use ($task): void {
                $query->where('priority', '>', $task->priority)
                    ->orWhere(function (Builder $same) use ($task): void {
                        $same->where('priority', $task->priority)->where(function (Builder $older) use ($task): void {
                            $older->where('created_at', '<', $task->createdAt)
                                ->orWhere(fn (Builder $tie) => $tie->where('created_at', $task->createdAt)->where('id', '<', $task->id));
                        });
                    });
            })
            ->count();
    }

    public function summaryOf(string $runId): FetchTaskSummary
    {
        /** @var array<string, int> $states */
        $states = [];
        /** @var array<string, int> $outcomes */
        $outcomes = [];

        $rows = FetchTaskRecord::query()
            ->where('ingestion_run_id', $runId)
            ->whereNotNull('activated_at')
            ->selectRaw('state, outcome, count(*) as total')
            ->groupBy('state', 'outcome')
            ->get();

        foreach ($rows as $row) {
            $total = (int) $row->getAttribute('total');
            $state = $row->state->value;
            $states[$state] = ($states[$state] ?? 0) + $total;

            if ($row->outcome !== null) {
                $outcomes[$row->outcome->value] = ($outcomes[$row->outcome->value] ?? 0) + $total;
            }
        }

        return new FetchTaskSummary(
            open: ($states['pending'] ?? 0) + ($states['running'] ?? 0),
            done: $states['done'] ?? 0,
            failed: $states['failed'] ?? 0,
            skipped: $states['skipped'] ?? 0,
            created: $outcomes['created'] ?? 0,
            changed: $outcomes['changed'] ?? 0,
            unchanged: ($outcomes['unchanged'] ?? 0),
            unavailable: $outcomes['unavailable'] ?? 0,
        );
    }

    public function skipActiveOfSource(string $sourceId, string $reason, DateTimeImmutable $now): array
    {
        $query = fn (): Builder => $this->activeOpen()->where('source_id', $sourceId);
        $runIds = $query()->distinct()->pluck('ingestion_run_id')->map(strval(...))->values()->all();

        $query()->update($this->skipColumns($reason, $now));

        return array_values($runIds);
    }

    public function returnActiveToBacklog(string $sourceId, DateTimeImmutable $now): array
    {
        $query = fn (): Builder => $this->activeOpen()->where('source_id', $sourceId);
        $runIds = $query()->distinct()->pluck('ingestion_run_id')->map(strval(...))->values()->all();

        $query()->update([
            'state' => FetchTaskState::Pending->value,
            'activated_at' => null,
            'not_before' => null,
            'dispatched_at' => null,
            'updated_at' => $now,
        ]);

        return array_values($runIds);
    }

    public function skipActiveOfRun(string $runId, string $reason, DateTimeImmutable $now): int
    {
        return $this->activeOpen()->where('ingestion_run_id', $runId)->update($this->skipColumns($reason, $now));
    }

    public function dispatchable(string $sourceId, DateTimeImmutable $now, DateTimeImmutable $dispatchedBefore, int $limit): array
    {
        return array_values(FetchTaskRecord::query()
            ->where('source_id', $sourceId)
            ->where('state', FetchTaskState::Pending->value)
            ->whereNotNull('activated_at')
            ->where(fn (Builder $query) => $query->whereNull('not_before')->orWhere('not_before', '<=', $now))
            ->where(fn (Builder $query) => $query->whereNull('dispatched_at')->orWhere('dispatched_at', '<', $dispatchedBefore))
            ->orderBy('not_before')
            ->orderByDesc('priority')
            ->orderBy('id')
            ->limit(max(0, $limit))
            ->get()
            ->map(fn (FetchTaskRecord $record): FetchTask => $this->toDomain($record))
            ->all());
    }

    public function releaseStaleRunning(DateTimeImmutable $touchedBefore, DateTimeImmutable $now): int
    {
        $stale = fn (): Builder => FetchTaskRecord::query()
            ->where('state', FetchTaskState::Running->value)
            ->where('updated_at', '<', $touchedBefore);

        $failed = $stale()->whereRaw('max_attempts <= attempts + 1')->update([
            'state' => FetchTaskState::Failed->value,
            'attempts' => DB::raw('attempts + 1'),
            'last_error_code' => 'worker_lost',
            'finished_at' => $now,
            'updated_at' => $now,
        ]);

        $reset = $stale()->update([
            'state' => FetchTaskState::Pending->value,
            'attempts' => DB::raw('attempts + 1'),
            'last_error_code' => 'worker_lost',
            'not_before' => $now,
            'dispatched_at' => null,
            'updated_at' => $now,
        ]);

        return $failed + $reset;
    }

    public function sourceIdsWithActiveTasks(): array
    {
        return array_values($this->activeOpen()->distinct()->pluck('source_id')->map(strval(...))->all());
    }

    public function lastActivityAt(string $runId): ?DateTimeImmutable
    {
        $latest = FetchTaskRecord::query()->where('ingestion_run_id', $runId)->max('updated_at');

        return $latest === null ? null : new DateTimeImmutable((string) $latest);
    }

    /**
     * @return Builder<FetchTaskRecord>
     */
    private function backlogEntries(): Builder
    {
        return FetchTaskRecord::query()->where('state', FetchTaskState::Pending->value)->whereNull('activated_at');
    }

    /**
     * @return Builder<FetchTaskRecord>
     */
    private function activeOpen(): Builder
    {
        return FetchTaskRecord::query()->whereIn('state', [FetchTaskState::Pending->value, FetchTaskState::Running->value])->whereNotNull('activated_at');
    }

    /**
     * @return Builder<FetchTaskRecord>
     */
    private function open(): Builder
    {
        return FetchTaskRecord::query()->whereIn('state', [FetchTaskState::Pending->value, FetchTaskState::Running->value]);
    }

    /**
     * @return array<string, mixed>
     */
    private function skipColumns(string $reason, DateTimeImmutable $now): array
    {
        return [
            'state' => FetchTaskState::Skipped->value,
            'last_error_code' => mb_substr($reason, 0, 64),
            'finished_at' => $now,
            'updated_at' => $now,
        ];
    }

    private function toDomain(FetchTaskRecord $record): FetchTask
    {
        return new FetchTask(
            id: $record->id,
            sourceId: $record->source_id,
            runId: $record->ingestion_run_id,
            externalId: $record->external_id,
            url: $record->url,
            state: $record->state,
            priority: $record->priority,
            attempts: $record->attempts,
            maxAttempts: $record->max_attempts,
            notBefore: $record->not_before?->toDateTimeImmutable(),
            activatedAt: $record->activated_at?->toDateTimeImmutable(),
            dispatchedAt: $record->dispatched_at?->toDateTimeImmutable(),
            lastCheckedAt: $record->last_checked_at?->toDateTimeImmutable(),
            hints: $record->hints,
            lastErrorCode: $record->last_error_code,
            outcome: $record->outcome,
            httpStatus: $record->http_status,
            createdAt: $record->created_at->toDateTimeImmutable(),
            updatedAt: $record->updated_at->toDateTimeImmutable(),
            relevance: $record->relevance,
            sourceLastmod: $record->source_lastmod?->toDateTimeImmutable(),
        );
    }
}

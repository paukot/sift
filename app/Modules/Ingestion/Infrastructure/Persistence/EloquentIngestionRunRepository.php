<?php

namespace App\Modules\Ingestion\Infrastructure\Persistence;

use App\Modules\Ingestion\Application\Contracts\IngestionRunRepository;
use App\Modules\Ingestion\Application\Data\NewIngestionError;
use App\Modules\Ingestion\Application\Data\NewIngestionRun;
use App\Modules\Ingestion\Application\Data\StartedRun;
use App\Modules\Ingestion\Domain\IngestionRun;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\RunCounts;
use App\Modules\Ingestion\Infrastructure\Models\IngestionErrorRecord;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Shared\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class EloquentIngestionRunRepository implements IngestionRunRepository
{
    public function __construct(
        private IngestionRunMapper $mapper,
        private Clock $clock,
    ) {}

    public function createOrGet(NewIngestionRun $run): StartedRun
    {
        $now = $this->clock->now();

        $inserted = IngestionRunRecord::query()->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'source_id' => $run->sourceId,
            'source_policy_id' => $run->sourcePolicyId,
            'correlation_id' => $run->correlationId,
            'trigger' => $run->trigger->value,
            'status' => IngestionRunStatus::Queued->value,
            'idempotency_key' => $run->idempotencyKey,
            'metrics' => '{}',
            'created_at' => $now,
            'updated_at' => $now,
        ]) === 1;

        $record = IngestionRunRecord::query()->where('idempotency_key', $run->idempotencyKey)->firstOrFail();

        return new StartedRun($this->toDomain($record), $inserted);
    }

    public function findByKey(string $idempotencyKey): ?IngestionRun
    {
        $record = IngestionRunRecord::query()->where('idempotency_key', $idempotencyKey)->first();

        return $record === null ? null : $this->toDomain($record);
    }

    public function latestCreatedAt(string $sourceId): ?DateTimeImmutable
    {
        $record = $this->latestRecordOf($sourceId);

        return $record?->created_at->toDateTimeImmutable();
    }

    public function retryNotBefore(string $sourceId): ?DateTimeImmutable
    {
        return $this->latestRecordOf($sourceId)?->retry_not_before?->toDateTimeImmutable();
    }

    public function latestFinishedStatus(string $sourceId): ?IngestionRunStatus
    {
        return IngestionRunRecord::query()
            ->where('source_id', $sourceId)
            ->whereNotIn('status', $this->unfinishedStatuses())
            ->orderByDesc('finished_at')
            ->first()?->status;
    }

    public function holdUntil(string $runId, DateTimeImmutable $notBefore): void
    {
        IngestionRunRecord::query()->whereKey($runId)->update([
            'retry_not_before' => $notBefore,
            'updated_at' => $this->clock->now(),
        ]);
    }

    public function saveCounts(string $runId, RunCounts $counts): void
    {
        IngestionRunRecord::query()
            ->whereKey($runId)
            ->whereIn('status', $this->unfinishedStatuses())
            ->update([...$this->countColumns($counts), 'updated_at' => $this->clock->now()]);
    }

    public function markRunning(string $runId, string $adapterVersion, DateTimeImmutable $startedAt): void
    {
        $unfinished = fn () => IngestionRunRecord::query()->whereKey($runId)->whereIn('status', $this->unfinishedStatuses());

        $unfinished()->update([
            'status' => IngestionRunStatus::Running->value,
            'adapter_version' => $adapterVersion,
            'updated_at' => $this->clock->now(),
        ]);

        $unfinished()->whereNull('started_at')->update([
            'started_at' => $startedAt,
            'updated_at' => $this->clock->now(),
        ]);
    }

    public function markQueued(string $runId, RunCounts $counts): void
    {
        IngestionRunRecord::query()
            ->whereKey($runId)
            ->whereIn('status', $this->unfinishedStatuses())
            ->update([...$this->countColumns($counts), 'status' => IngestionRunStatus::Queued->value, 'updated_at' => $this->clock->now()]);
    }

    public function finish(string $runId, IngestionRunStatus $status, RunCounts $counts, array $metrics, DateTimeImmutable $finishedAt): bool
    {
        return IngestionRunRecord::query()
            ->whereKey($runId)
            ->whereIn('status', $this->unfinishedStatuses())
            ->update([
                ...$this->countColumns($counts),
                'status' => $status->value,
                'metrics' => json_encode($metrics, JSON_THROW_ON_ERROR),
                'finished_at' => $finishedAt,
                'updated_at' => $this->clock->now(),
            ]) === 1;
    }

    public function recordError(NewIngestionError $error): void
    {
        DB::transaction(function () use ($error): void {
            IngestionErrorRecord::query()->create([
                'ingestion_run_id' => $error->runId,
                'listing_reference' => $error->listingReference,
                'failure_category' => $error->failureCategory,
                'code' => $error->code,
                'message' => $error->message,
                'context' => $error->context,
                'retryable' => $error->retryable,
                'occurred_at' => $error->occurredAt,
            ]);

            IngestionRunRecord::query()->whereKey($error->runId)->increment('error_count', 1, ['updated_at' => $this->clock->now()]);
        });
    }

    public function findById(string $runId): ?IngestionRun
    {
        $record = IngestionRunRecord::query()->find($runId);

        return $record === null ? null : $this->toDomain($record);
    }

    public function lockUnfinished(string $runId): ?IngestionRun
    {
        $record = IngestionRunRecord::query()
            ->whereKey($runId)
            ->whereIn('status', $this->unfinishedStatuses())
            ->lockForUpdate()
            ->first();

        return $record === null ? null : $this->toDomain($record);
    }

    public function mergeMetrics(string $runId, array $metrics): void
    {
        DB::update(
            "UPDATE ingestion_runs SET metrics = COALESCE(metrics, '{}'::jsonb) || ?::jsonb, updated_at = ? WHERE id = ?",
            [json_encode($metrics, JSON_THROW_ON_ERROR), $this->clock->now(), $runId],
        );
    }

    public function incrementRequests(string $runId, int $by): void
    {
        if ($by <= 0) {
            return;
        }

        IngestionRunRecord::query()->whereKey($runId)->increment('requests_count', $by, ['updated_at' => $this->clock->now()]);
    }

    public function incrementMetrics(string $runId, array $deltas): void
    {
        $allowed = ['bytes_downloaded', 'parse_failures', 'invalid', 'quarantined'];
        $clauses = [];
        $bindings = [];

        foreach ($deltas as $key => $delta) {
            if ($delta === 0 || ! in_array($key, $allowed, true)) {
                continue;
            }

            $clauses[] = "'{$key}', to_jsonb(COALESCE((metrics->>'{$key}')::bigint, 0) + ?::bigint)";
            $bindings[] = $delta;
        }

        if ($clauses === []) {
            return;
        }

        $bindings[] = $this->clock->now();
        $bindings[] = $runId;

        DB::update(
            "UPDATE ingestion_runs SET metrics = COALESCE(metrics, '{}'::jsonb) || jsonb_build_object(".implode(', ', $clauses).'), updated_at = ? WHERE id = ?',
            $bindings,
        );
    }

    public function fetchingRuns(): array
    {
        return array_values(IngestionRunRecord::query()
            ->whereIn('status', $this->unfinishedStatuses())
            ->whereRaw("metrics->>'phase' = ?", ['fetching'])
            ->orderBy('created_at')
            ->get()
            ->map(fn (IngestionRunRecord $record): IngestionRun => $this->toDomain($record))
            ->all());
    }

    public function hasOpenFetchingRun(string $sourceId): bool
    {
        return IngestionRunRecord::query()
            ->where('source_id', $sourceId)
            ->whereIn('status', $this->unfinishedStatuses())
            ->whereRaw("metrics->>'phase' = ?", ['fetching'])
            ->exists();
    }

    public function hasUnfinishedRun(string $sourceId): bool
    {
        return IngestionRunRecord::query()
            ->where('source_id', $sourceId)
            ->whereIn('status', $this->unfinishedStatuses())
            ->exists();
    }

    public function hasSupersedingRun(IngestionRun $run): bool
    {
        return IngestionRunRecord::query()
            ->where('source_id', $run->sourceId)
            ->where('created_at', '>', $run->createdAt)
            ->whereKeyNot($run->id)
            ->whereIn('status', [IngestionRunStatus::Running->value, IngestionRunStatus::Succeeded->value, IngestionRunStatus::Partial->value])
            ->exists();
    }

    private function latestRecordOf(string $sourceId): ?IngestionRunRecord
    {
        return IngestionRunRecord::query()->where('source_id', $sourceId)->latest('created_at')->first();
    }

    /**
     * @return list<string>
     */
    private function unfinishedStatuses(): array
    {
        return [IngestionRunStatus::Queued->value, IngestionRunStatus::Running->value];
    }

    /**
     * @return array<string, int>
     */
    private function countColumns(RunCounts $counts): array
    {
        return [
            'requests_count' => $counts->requests,
            'discovered_count' => $counts->discovered,
            'created_count' => $counts->created,
            'changed_count' => $counts->changed,
            'unchanged_count' => $counts->unchanged,
            'missing_count' => $counts->missing,
        ];
    }

    private function toDomain(IngestionRunRecord $record): IngestionRun
    {
        return $this->mapper->toDomain($record);
    }
}

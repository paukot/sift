<?php

namespace App\Modules\Summaries\Infrastructure\Persistence;

use App\Modules\Summaries\Application\Contracts\SummaryRepository;
use App\Modules\Summaries\Application\Data\NewSummaryJob;
use App\Modules\Summaries\Application\Data\StoredSummary;
use App\Modules\Summaries\Application\Data\SummaryJob;
use App\Modules\Summaries\Application\Data\SummaryResult;
use App\Modules\Summaries\Domain\SummaryJobStatus;
use App\Modules\Summaries\Infrastructure\Models\AiSummaryJobRecord;
use App\Modules\Summaries\Infrastructure\Models\AiSummaryRecord;
use App\Shared\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class EloquentSummaryRepository implements SummaryRepository
{
    public function __construct(private Clock $clock) {}

    public function findOrCreate(NewSummaryJob $job): SummaryJob
    {
        $now = $this->clock->now();

        DB::table('ai_summary_jobs')->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'source_listing_id' => $job->listingId,
            'snapshot_id' => $job->snapshotId,
            'provider' => $job->provider,
            'model' => $job->model,
            'prompt_version' => $job->promptVersion,
            'schema_version' => $job->schemaVersion,
            'policy_version' => $job->policyVersion,
            'language' => $job->language,
            'input_hash' => $job->inputHash,
            'cache_key' => $job->cacheKey,
            'status' => SummaryJobStatus::Pending->value,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->toJob(AiSummaryJobRecord::query()
            ->where('snapshot_id', $job->snapshotId)
            ->where('cache_key', $job->cacheKey)
            ->firstOrFail());
    }

    public function find(string $jobId): ?SummaryJob
    {
        $record = AiSummaryJobRecord::query()->find($jobId);

        return $record === null ? null : $this->toJob($record);
    }

    public function claim(string $jobId): ?SummaryJob
    {
        $claimed = $this->due()->whereKey($jobId)->update([
            'status' => SummaryJobStatus::Running,
            'attempts' => DB::raw('attempts + 1'),
            'updated_at' => $this->clock->now(),
        ]);

        return $claimed === 1 ? $this->find($jobId) : null;
    }

    public function reopen(string $jobId): void
    {
        AiSummaryJobRecord::query()->whereKey($jobId)->where('status', SummaryJobStatus::Failed)->update([
            'status' => SummaryJobStatus::Pending,
            'attempts' => 0,
            'error_code' => null,
            'not_before' => null,
            'updated_at' => $this->clock->now(),
        ]);
    }

    public function retryLater(string $jobId, string $errorCode, DateTimeImmutable $notBefore, bool $countAttempt = true): void
    {
        AiSummaryJobRecord::query()->whereKey($jobId)->update([
            'status' => SummaryJobStatus::Pending,
            'error_code' => $errorCode,
            'not_before' => $notBefore,
            'attempts' => DB::raw($countAttempt ? 'attempts' : 'GREATEST(attempts - 1, 0)'),
            'updated_at' => $this->clock->now(),
        ]);
    }

    public function fail(string $jobId, string $errorCode): void
    {
        AiSummaryJobRecord::query()->whereKey($jobId)->update([
            'status' => SummaryJobStatus::Failed,
            'error_code' => $errorCode,
            'not_before' => null,
            'updated_at' => $this->clock->now(),
        ]);
    }

    public function delete(string $jobId): void
    {
        AiSummaryJobRecord::query()->whereKey($jobId)->delete();
    }

    public function succeed(string $jobId, array $output, SummaryResult $result, int $costMicroUsd): void
    {
        DB::transaction(function () use ($jobId, $output, $result, $costMicroUsd): void {
            $this->store($jobId, $output, $this->clock->now()->toDateTimeImmutable(), [
                'input_tokens' => $result->inputTokens,
                'output_tokens' => $result->outputTokens,
                'cost_micro_usd' => $costMicroUsd,
            ]);
        });
    }

    public function succeedFromCache(string $jobId, string $cacheKey): bool
    {
        return DB::transaction(function () use ($jobId, $cacheKey): bool {
            // An invalidated summary still answers for identical input: the
            // snapshot moved on, the text that was summarized did not change.
            $earlier = AiSummaryRecord::query()
                ->whereIn('job_id', AiSummaryJobRecord::query()->select('id')->where('cache_key', $cacheKey)->whereKeyNot($jobId))
                ->orderByDesc('generated_at')
                ->first();

            if ($earlier === null) {
                return false;
            }

            $this->store($jobId, $earlier->output, $earlier->generated_at, ['cache_hit' => true]);

            return true;
        });
    }

    public function summariesForSnapshots(array $snapshotIds): array
    {
        if ($snapshotIds === []) {
            return [];
        }

        $summaries = [];
        $records = AiSummaryRecord::query()
            ->with('job')
            ->whereIn('snapshot_id', $snapshotIds)
            ->whereNull('invalidated_at')
            ->orderBy('generated_at')
            ->orderBy('id')
            ->get();

        foreach ($records as $record) {
            $summaries[$record->snapshot_id] = new StoredSummary(
                snapshotId: $record->snapshot_id,
                output: $record->output,
                provider: $record->job->provider,
                model: $record->job->model,
                promptVersion: $record->job->prompt_version,
                schemaVersion: $record->job->schema_version,
                inputHash: $record->job->input_hash,
                generatedAt: $record->generated_at,
            );
        }

        return $summaries;
    }

    public function jobsForSnapshots(array $snapshotIds): array
    {
        if ($snapshotIds === []) {
            return [];
        }

        $jobs = [];

        foreach (AiSummaryJobRecord::query()->whereIn('snapshot_id', $snapshotIds)->orderBy('updated_at')->orderBy('id')->get() as $record) {
            $jobs[$record->snapshot_id] = $this->toJob($record);
        }

        return $jobs;
    }

    public function invalidateSnapshot(string $snapshotId, string $reason): void
    {
        DB::transaction(function () use ($snapshotId, $reason): void {
            AiSummaryRecord::query()->where('snapshot_id', $snapshotId)->whereNull('invalidated_at')->update([
                'invalidated_at' => $this->clock->now(),
                'invalidation_reason' => $reason,
                'updated_at' => $this->clock->now(),
            ]);

            AiSummaryJobRecord::query()
                ->where('snapshot_id', $snapshotId)
                ->where('status', '!=', SummaryJobStatus::Succeeded)
                ->delete();
        });
    }

    public function deleteForSource(string $sourceId): int
    {
        // Summaries go with their jobs by cascade.
        return DB::table('ai_summary_jobs')
            ->whereIn('source_listing_id', DB::table('source_listings')->select('id')->where('source_id', $sourceId))
            ->delete();
    }

    public function deleteForSnapshots(array $snapshotIds): int
    {
        return $snapshotIds === [] ? 0 : DB::table('ai_summary_jobs')->whereIn('snapshot_id', $snapshotIds)->delete();
    }

    public function sourceIdsWithJobs(): array
    {
        return array_values(DB::table('ai_summary_jobs')
            ->join('source_listings', 'source_listings.id', '=', 'ai_summary_jobs.source_listing_id')
            ->distinct()
            ->pluck('source_listings.source_id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all());
    }

    public function releaseStale(DateTimeImmutable $startedBefore): int
    {
        return AiSummaryJobRecord::query()
            ->where('status', SummaryJobStatus::Running)
            ->where('updated_at', '<', $startedBefore)
            ->update(['status' => SummaryJobStatus::Pending, 'updated_at' => $this->clock->now()]);
    }

    public function duePendingIds(int $limit): array
    {
        return array_values($this->due()->orderBy('created_at')->orderBy('id')->limit($limit)->pluck('id')->all());
    }

    public function counts(): array
    {
        $counts = [];
        $rows = DB::table('ai_summary_jobs')
            ->selectRaw('status, error_code, count(*) as total')
            ->groupBy('status', 'error_code')
            ->orderBy('status')
            ->orderBy('error_code')
            ->get();

        foreach ($rows as $row) {
            $key = $row->error_code === null ? (string) $row->status : "{$row->status}:{$row->error_code}";
            $counts[$key] = (int) $row->total;
        }

        return $counts;
    }

    /**
     * @return Builder<AiSummaryJobRecord>
     */
    private function due(): Builder
    {
        $now = $this->clock->now();

        return AiSummaryJobRecord::query()
            ->where('status', SummaryJobStatus::Pending)
            ->where(static fn (Builder $query) => $query->whereNull('not_before')->orWhere('not_before', '<=', $now));
    }

    /**
     * @param  array<string, mixed>  $output
     * @param  array<string, int|bool>  $accounting
     */
    private function store(string $jobId, array $output, DateTimeImmutable $generatedAt, array $accounting): void
    {
        $job = AiSummaryJobRecord::query()->whereKey($jobId)->lockForUpdate()->first();

        // Invalidated or purged while the provider was answering.
        if ($job === null) {
            return;
        }

        $job->forceFill($accounting + [
            'status' => SummaryJobStatus::Succeeded,
            'error_code' => null,
            'not_before' => null,
            'updated_at' => $this->clock->now(),
        ])->save();

        $record = new AiSummaryRecord;
        $record->forceFill([
            'job_id' => $job->id,
            'snapshot_id' => $job->snapshot_id,
            'output' => $output,
            'generated_at' => $generatedAt,
        ])->save();
    }

    private function toJob(AiSummaryJobRecord $record): SummaryJob
    {
        return new SummaryJob(
            id: $record->id,
            listingId: $record->source_listing_id,
            snapshotId: $record->snapshot_id,
            cacheKey: $record->cache_key,
            inputHash: $record->input_hash,
            status: $record->status,
            attempts: $record->attempts,
            errorCode: $record->error_code,
            notBefore: $record->not_before,
            updatedAt: $record->updated_at,
        );
    }
}

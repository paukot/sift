<?php

namespace App\Modules\Ingestion\Infrastructure\Persistence;

use App\Modules\Ingestion\Application\Contracts\QuarantinedRecordRepository;
use App\Modules\Ingestion\Application\Data\QuarantinedItem;
use App\Modules\Ingestion\Application\Data\QuarantinedPage;
use App\Modules\Ingestion\Application\Data\QuarantineEntry;
use App\Modules\Ingestion\Domain\QuarantineStatus;
use App\Modules\Ingestion\Infrastructure\Models\QuarantinedRecord;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EloquentQuarantinedRecordRepository implements QuarantinedRecordRepository
{
    public function record(QuarantineEntry $entry, DateTimeImmutable $now): string
    {
        if ($entry->externalId !== null) {
            return DB::transaction(function () use ($entry, $now): string {
                $existing = QuarantinedRecord::query()
                    ->where('source_id', $entry->sourceId)
                    ->where('external_id', $entry->externalId)
                    ->where('reason_code', $entry->reasonCode)
                    ->where('status', QuarantineStatus::Open->value)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    $existing->forceFill([
                        'ingestion_run_id' => $entry->runId,
                        'url' => $entry->url ?? $existing->url,
                        'stage' => $entry->stage,
                        'failure_category' => $entry->failureCategory,
                        'message' => $entry->message,
                        'context' => $entry->context,
                        'content_hash' => $entry->contentHash ?? $existing->content_hash,
                        'raw_record_id' => $entry->rawRecordId ?? $existing->raw_record_id,
                        'occurrences' => $existing->occurrences + 1,
                        'last_seen_at' => $now,
                        'updated_at' => $now,
                    ])->save();

                    return $existing->id;
                }

                return $this->insert($entry, $now);
            });
        }

        return $this->insert($entry, $now);
    }

    public function resolveForListing(string $sourceId, string $externalId, string $runId, DateTimeImmutable $now): int
    {
        return QuarantinedRecord::query()
            ->where('source_id', $sourceId)
            ->where('external_id', $externalId)
            ->where('status', QuarantineStatus::Open->value)
            ->update([
                'status' => QuarantineStatus::Resolved->value,
                'resolved_at' => $now,
                'resolved_by_run_id' => $runId,
                'updated_at' => $now,
            ]);
    }

    public function discard(string $recordId, ?string $note, DateTimeImmutable $now): bool
    {
        return QuarantinedRecord::query()
            ->whereKey($recordId)
            ->where('status', QuarantineStatus::Open->value)
            ->update([
                'status' => QuarantineStatus::Discarded->value,
                'resolved_at' => $now,
                'resolution_note' => $note,
                'updated_at' => $now,
            ]) === 1;
    }

    public function find(string $recordId): ?QuarantinedItem
    {
        $record = QuarantinedRecord::query()->find($recordId);

        return $record === null ? null : $this->toItem($record);
    }

    public function openPage(?string $sourceId, int $page, int $perPage): QuarantinedPage
    {
        $page = max(1, $page);
        $perPage = max(1, $perPage);

        $query = QuarantinedRecord::query()
            ->where('status', QuarantineStatus::Open->value);

        if ($sourceId !== null) {
            $query->where('source_id', $sourceId);
        }

        $total = (clone $query)->count();

        $records = $query
            ->orderByDesc('last_seen_at')
            ->orderBy('id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage + 1)
            ->get();

        $hasMore = $records->count() > $perPage;
        $slice = $records->take($perPage)->values();

        return new QuarantinedPage(
            items: array_values($slice->map($this->toItem(...))->all()),
            page: $page,
            perPage: $perPage,
            hasMore: $hasMore,
            total: $total,
        );
    }

    public function openCountsBySource(array $sourceIds): array
    {
        if ($sourceIds === []) {
            return [];
        }

        $rows = QuarantinedRecord::query()
            ->whereIn('source_id', $sourceIds)
            ->where('status', QuarantineStatus::Open->value)
            ->groupBy('source_id')
            ->selectRaw('source_id, count(*) as total')
            ->toBase()
            ->get();

        $counts = array_fill_keys($sourceIds, 0);

        foreach ($rows as $row) {
            $counts[(string) $row->source_id] = (int) $row->total;
        }

        return $counts;
    }

    private function insert(QuarantineEntry $entry, DateTimeImmutable $now): string
    {
        $id = (string) Str::uuid7();

        QuarantinedRecord::query()->insert([
            'id' => $id,
            'source_id' => $entry->sourceId,
            'ingestion_run_id' => $entry->runId,
            'external_id' => $entry->externalId,
            'url' => $entry->url,
            'stage' => $entry->stage->value,
            'failure_category' => $entry->failureCategory,
            'reason_code' => $entry->reasonCode,
            'message' => $entry->message,
            'context' => json_encode($entry->context === [] ? new \stdClass : $entry->context, JSON_THROW_ON_ERROR),
            'content_hash' => $entry->contentHash,
            'raw_record_id' => $entry->rawRecordId,
            'status' => QuarantineStatus::Open->value,
            'occurrences' => 1,
            'first_seen_at' => $now,
            'last_seen_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id;
    }

    private function toItem(QuarantinedRecord $record): QuarantinedItem
    {
        return new QuarantinedItem(
            id: $record->id,
            sourceId: $record->source_id,
            runId: $record->ingestion_run_id,
            externalId: $record->external_id,
            url: $record->url,
            stage: $record->stage,
            failureCategory: $record->failure_category,
            reasonCode: $record->reason_code,
            message: $record->message,
            context: $record->context,
            contentHash: $record->content_hash,
            rawRecordId: $record->raw_record_id,
            status: $record->status,
            occurrences: $record->occurrences,
            firstSeenAt: $record->first_seen_at->toDateTimeImmutable(),
            lastSeenAt: $record->last_seen_at->toDateTimeImmutable(),
            resolvedAt: $record->resolved_at?->toDateTimeImmutable(),
            resolvedByRunId: $record->resolved_by_run_id,
            resolutionNote: $record->resolution_note,
        );
    }
}

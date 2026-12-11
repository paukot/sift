<?php

namespace App\Modules\Ingestion\Infrastructure\Persistence;

use App\Modules\Ingestion\Application\Contracts\IngestionRunReader;
use App\Modules\Ingestion\Application\Data\RecordedError;
use App\Modules\Ingestion\Application\Data\RunPage;
use App\Modules\Ingestion\Application\Data\SourceRunActivity;
use App\Modules\Ingestion\Domain\IngestionRun;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Infrastructure\Models\IngestionErrorRecord;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final readonly class EloquentIngestionRunReader implements IngestionRunReader
{
    public function __construct(private IngestionRunMapper $mapper) {}

    public function activityBySource(array $sourceIds): array
    {
        if ($sourceIds === []) {
            return [];
        }

        $lastAttempted = $this->newestRunPerSource($sourceIds, null);
        $lastFinished = $this->newestRunPerSource($sourceIds, $this->finalStatusValues());
        $lastSucceeded = $this->lastSucceededAtPerSource($sourceIds);

        $activity = [];

        foreach ($sourceIds as $sourceId) {
            $activity[$sourceId] = new SourceRunActivity(
                lastAttempted: $lastAttempted[$sourceId] ?? null,
                lastFinished: $lastFinished[$sourceId] ?? null,
                lastSucceededAt: $lastSucceeded[$sourceId] ?? null,
            );
        }

        return $activity;
    }

    public function runsOfSource(string $sourceId, int $limit, ?string $cursor): RunPage
    {
        $page = IngestionRunRecord::query()
            ->where('source_id', $sourceId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate(perPage: $limit, cursor: $cursor);

        return new RunPage(
            runs: array_values(array_map(
                fn (IngestionRunRecord $record): IngestionRun => $this->mapper->toDomain($record),
                $page->items(),
            )),
            nextCursor: $page->nextCursor()?->encode(),
            previousCursor: $page->previousCursor()?->encode(),
        );
    }

    public function recentErrorsOfSource(string $sourceId, int $limit): array
    {
        return array_values(IngestionErrorRecord::query()
            ->whereIn('ingestion_run_id', IngestionRunRecord::query()->select('id')->where('source_id', $sourceId))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(static fn (IngestionErrorRecord $error): RecordedError => new RecordedError(
                runId: $error->ingestion_run_id,
                failureCategory: $error->failure_category,
                code: $error->code,
                message: $error->message,
                retryable: $error->retryable,
                listingReference: $error->listing_reference,
                occurredAt: $error->occurred_at->toDateTimeImmutable(),
            ))
            ->all());
    }

    /**
     * One query: the newest run of each source, optionally among some statuses.
     *
     * @param  list<string>  $sourceIds
     * @param  list<string>|null  $statuses
     * @return array<string, IngestionRun>
     */
    private function newestRunPerSource(array $sourceIds, ?array $statuses): array
    {
        $runs = IngestionRunRecord::query()
            ->whereIn('source_id', $sourceIds)
            ->when($statuses !== null, static fn (Builder $query): Builder => $query->whereIn('status', $statuses ?? []))
            ->distinct('source_id')
            ->orderBy('source_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $bySource = [];

        foreach ($runs as $run) {
            $bySource[$run->source_id] = $this->mapper->toDomain($run);
        }

        return $bySource;
    }

    /**
     * @param  list<string>  $sourceIds
     * @return array<string, \DateTimeImmutable>
     */
    private function lastSucceededAtPerSource(array $sourceIds): array
    {
        $rows = IngestionRunRecord::query()
            ->whereIn('source_id', $sourceIds)
            ->where('status', IngestionRunStatus::Succeeded->value)
            ->whereNotNull('finished_at')
            ->groupBy('source_id')
            ->selectRaw('source_id, max(finished_at) as last_succeeded_at')
            ->toBase()
            ->get();

        $bySource = [];

        foreach ($rows as $row) {
            $bySource[(string) $row->source_id] = CarbonImmutable::parse((string) $row->last_succeeded_at)->toDateTimeImmutable();
        }

        return $bySource;
    }

    /**
     * @return list<string>
     */
    private function finalStatusValues(): array
    {
        return array_values(array_map(
            static fn (IngestionRunStatus $status): string => $status->value,
            array_filter(IngestionRunStatus::cases(), static fn (IngestionRunStatus $status): bool => $status->isTerminal()),
        ));
    }
}

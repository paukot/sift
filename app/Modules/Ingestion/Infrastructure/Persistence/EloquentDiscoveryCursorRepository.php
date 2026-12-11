<?php

namespace App\Modules\Ingestion\Infrastructure\Persistence;

use App\Modules\Ingestion\Application\Contracts\DiscoveryCursorRepository;
use App\Modules\Ingestion\Application\Data\DiscoveryState;
use App\Modules\Ingestion\Domain\DiscoveryCursorConflict;
use App\Modules\Ingestion\Infrastructure\Models\SourceCursorRecord;
use App\Shared\Clock\Clock;
use Illuminate\Support\Str;

final readonly class EloquentDiscoveryCursorRepository implements DiscoveryCursorRepository
{
    public function __construct(private Clock $clock) {}

    public function find(string $sourceId): DiscoveryState
    {
        $record = SourceCursorRecord::query()
            ->where('source_id', $sourceId)
            ->where('kind', SourceCursorRecord::KIND_DISCOVERY)
            ->first();

        return $record === null ? DiscoveryState::fresh($sourceId) : $this->toState($record);
    }

    public function save(DiscoveryState $state): DiscoveryState
    {
        $now = $this->clock->now();
        $nextVersion = $state->version + 1;
        $columns = [
            'value' => json_encode($this->valueOf($state), JSON_THROW_ON_ERROR),
            'adapter_version' => $state->adapterVersion,
            'last_success_at' => $state->lastSuccessAt,
            'version' => $nextVersion,
            'updated_at' => $now,
        ];

        if ($state->version === 0) {
            $inserted = SourceCursorRecord::query()->insertOrIgnore([
                ...$columns,
                'id' => (string) Str::uuid7(),
                'source_id' => $state->sourceId,
                'kind' => SourceCursorRecord::KIND_DISCOVERY,
                'created_at' => $now,
            ]) === 1;

            if (! $inserted) {
                throw DiscoveryCursorConflict::forSource($state->sourceId, 0);
            }
        } else {
            $updated = SourceCursorRecord::query()
                ->where('source_id', $state->sourceId)
                ->where('kind', SourceCursorRecord::KIND_DISCOVERY)
                ->where('version', $state->version)
                ->update($columns);

            if ($updated !== 1) {
                throw DiscoveryCursorConflict::forSource($state->sourceId, $state->version);
            }
        }

        return new DiscoveryState(
            $state->sourceId,
            $state->position,
            $state->pagesFetched,
            $state->runId,
            $state->completed,
            $state->progress,
            $state->adapterVersion,
            $state->lastSuccessAt,
            $nextVersion,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function valueOf(DiscoveryState $state): array
    {
        return [
            'position' => $state->position,
            'pages_fetched' => $state->pagesFetched,
            'run_id' => $state->runId,
            'completed' => $state->completed,
            'progress' => $state->progress,
        ];
    }

    private function toState(SourceCursorRecord $record): DiscoveryState
    {
        $value = $record->value;
        $position = $value['position'] ?? null;
        $pages = $value['pages_fetched'] ?? 0;
        $runId = $value['run_id'] ?? null;
        $progress = $value['progress'] ?? [];

        return new DiscoveryState(
            sourceId: $record->source_id,
            position: is_string($position) ? $position : null,
            pagesFetched: is_int($pages) ? $pages : 0,
            runId: is_string($runId) ? $runId : null,
            completed: ($value['completed'] ?? false) === true,
            progress: $this->progressOf($progress),
            adapterVersion: $record->adapter_version,
            lastSuccessAt: $record->last_success_at?->toDateTimeImmutable(),
            version: $record->version,
        );
    }

    /**
     * @return array<string, int|bool>
     */
    private function progressOf(mixed $progress): array
    {
        if (! is_array($progress)) {
            return [];
        }

        $clean = [];

        foreach ($progress as $key => $value) {
            if (is_string($key) && (is_int($value) || is_bool($value))) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}

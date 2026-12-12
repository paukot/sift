<?php

namespace Database\Factories;

use App\Modules\Ingestion\Domain\FetchTaskState;
use App\Modules\Ingestion\Infrastructure\Models\FetchTaskRecord;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A pending backlog entry of a new run of a new source. Pass `source_id` and
 * `ingestion_run_id` to attach it to existing rows.
 *
 * @extends Factory<FetchTaskRecord>
 */
class FetchTaskRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ingestion_run_id' => IngestionRunRecord::factory(),
            'source_id' => fn (array $attributes): string => IngestionRunRecord::query()->findOrFail($attributes['ingestion_run_id'])->source_id,
            'external_id' => 'task-'.Str::lower(Str::random(10)),
            'url' => 'https://example.test/job/'.Str::lower(Str::random(10)),
            'state' => FetchTaskState::Pending,
            'priority' => 100,
            'attempts' => 0,
            'max_attempts' => 3,
            'hints' => [],
        ];
    }

    public function activated(string $notBefore = '2026-12-11 12:00:00+00'): static
    {
        return $this->state(['activated_at' => $notBefore, 'not_before' => $notBefore]);
    }

    public function withState(FetchTaskState $state): static
    {
        return $this->state(['state' => $state]);
    }
}

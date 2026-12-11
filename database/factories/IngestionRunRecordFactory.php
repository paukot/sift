<?php

namespace Database\Factories;

use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\RunTrigger;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Sources\Infrastructure\Models\SourcePolicyRecord;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Builds a queued manual run for a new source and a new policy version of it.
 *
 * @extends Factory<IngestionRunRecord>
 */
class IngestionRunRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source_id' => Source::factory(),
            'source_policy_id' => fn (array $attributes): string => SourcePolicyRecord::factory()
                ->create(['source_id' => $attributes['source_id']])
                ->id,
            'adapter_version' => null,
            'correlation_id' => (string) Str::uuid(),
            'trigger' => RunTrigger::Manual,
            'status' => IngestionRunStatus::Queued,
            'idempotency_key' => 'source:factory:manual:'.Str::uuid(),
            'metrics' => [],
        ];
    }

    public function withStatus(IngestionRunStatus $status): static
    {
        return $this->state(['status' => $status]);
    }

    public function succeeded(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => IngestionRunStatus::Succeeded,
            'started_at' => '2026-12-11 12:00:00+00',
            'finished_at' => '2026-12-11 12:00:02+00',
            'discovered_count' => 3,
        ]);
    }
}

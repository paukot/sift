<?php

namespace Database\Factories;

use App\Modules\Ingestion\Domain\QuarantineStage;
use App\Modules\Ingestion\Domain\QuarantineStatus;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Ingestion\Infrastructure\Models\QuarantinedRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuarantinedRecord>
 */
class QuarantinedRecordFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source_id' => fn (array $attributes): string => IngestionRunRecord::query()->findOrFail($attributes['ingestion_run_id'])->source_id,
            'ingestion_run_id' => IngestionRunRecord::factory(),
            'external_id' => 'ext-'.$this->faker->unique()->numerify('####'),
            'url' => 'https://example.test/jobs/ext',
            'stage' => QuarantineStage::Parse,
            'failure_category' => 'parse_changed',
            'reason_code' => 'missing_selector',
            'message' => 'Required job posting block is missing.',
            'context' => ['selector' => 'script[type="application/ld+json"]'],
            'status' => QuarantineStatus::Open,
            'occurrences' => 1,
            'first_seen_at' => '2026-12-11 12:00:00+00',
            'last_seen_at' => '2026-12-11 12:00:00+00',
        ];
    }
}

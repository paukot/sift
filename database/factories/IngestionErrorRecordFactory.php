<?php

namespace Database\Factories;

use App\Modules\Ingestion\Infrastructure\Models\IngestionErrorRecord;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IngestionErrorRecord>
 */
class IngestionErrorRecordFactory extends Factory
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
            'listing_reference' => null,
            'failure_category' => 'retryable_transport',
            'code' => 'timeout',
            'message' => 'The source did not answer in time.',
            'context' => [],
            'retryable' => true,
            'occurred_at' => '2026-12-11 12:00:01+00',
        ];
    }
}

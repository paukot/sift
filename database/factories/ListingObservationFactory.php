<?php

namespace Database\Factories;

use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Listings\Domain\ObservationResult;
use App\Modules\Listings\Infrastructure\Models\ListingObservation;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds a present discovery observation in a new run of the listing's source.
 *
 * @extends Factory<ListingObservation>
 */
class ListingObservationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source_listing_id' => SourceListing::factory(),
            'ingestion_run_id' => fn (array $attributes): string => IngestionRunRecord::factory()
                ->create(['source_id' => SourceListing::query()->findOrFail($attributes['source_listing_id'])->source_id])
                ->id,
            'kind' => ObservationKind::Discovery,
            'observed_at' => '2026-12-11 12:00:00+00',
            'result' => ObservationResult::Present,
            'content_hash' => null,
            'snapshot_id' => null,
            'http_status' => null,
            'availability_signal' => null,
        ];
    }

    public function detail(): static
    {
        return $this->state(['kind' => ObservationKind::Detail]);
    }

    public function absent(): static
    {
        return $this->state(['result' => ObservationResult::Absent]);
    }
}

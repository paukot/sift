<?php

namespace Database\Factories;

use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Sources\Infrastructure\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds an active listing of a new source that has no snapshot yet.
 *
 * @extends Factory<SourceListing>
 */
class SourceListingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $externalId = (string) fake()->unique()->numberBetween(100_000, 99_999_999);

        return [
            'source_id' => Source::factory(),
            'external_id' => $externalId,
            'canonical_url' => 'https://jobs.example.test/offers/'.$externalId,
            'employer_id' => null,
            'current_snapshot_id' => null,
            'lifecycle_status' => LifecycleStatus::Active,
            'published_at' => null,
            'expires_at' => null,
            'first_seen_at' => '2026-12-11 12:00:00+00',
            'last_seen_at' => '2026-12-11 12:00:00+00',
            'last_checked_at' => null,
            'last_detail_fetched_at' => null,
            'missing_run_count' => 0,
        ];
    }

    public function stale(int $missingRuns = 2): static
    {
        return $this->state([
            'lifecycle_status' => LifecycleStatus::Stale,
            'missing_run_count' => $missingRuns,
        ]);
    }

    public function removed(int $missingRuns = 4): static
    {
        return $this->state([
            'lifecycle_status' => LifecycleStatus::Removed,
            'missing_run_count' => $missingRuns,
            'removed_at' => '2026-12-10 12:00:00+00',
        ]);
    }
}

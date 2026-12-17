<?php

namespace Database\Factories;

use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds the open first snapshot of a new listing. The content hash is random,
 * so it matches no real content.
 *
 * @extends Factory<ListingSnapshot>
 */
class ListingSnapshotFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->jobTitle();

        return [
            'source_listing_id' => SourceListing::factory(),
            'snapshot_number' => 1,
            'observed_at' => '2026-12-11 12:00:00+00',
            'valid_from' => '2026-12-11 12:00:00+00',
            'valid_to' => null,
            'adapter_version' => 'test-1',
            'parser_version' => 'test-1',
            'normalizer_version' => 'facets-1',
            'dictionary_version' => 'core-1',
            'hash_version' => 'content-1',
            'content_hash' => hash('sha256', (string) fake()->unique()->uuid()),
            'title' => $title,
            'normalized_title' => mb_strtolower($title),
            'description' => null,
            'description_hash' => null,
            'employer_id' => null,
            'role_term_id' => null,
            'seniority_term_id' => null,
            'work_mode' => null,
            'office_frequency' => null,
            'office_days_per_week' => null,
            'published_at' => null,
            'expires_at' => null,
            'locations' => [],
            'languages' => [],
            'source_attributes' => [],
            'field_confidence' => [],
            'warnings' => [],
            'canonical_content' => [],
            'raw_record_id' => null,
            'policy_version' => 1,
        ];
    }

    public function closed(string $validTo = '2026-12-12 12:00:00+00'): static
    {
        return $this->state(['valid_to' => $validTo]);
    }
}

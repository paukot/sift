<?php

namespace Database\Factories;

use App\Modules\Deduplication\Domain\ClusterStatus;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An active cluster around a fresh listing. The factory creates no membership;
 * use JobClusterMemberRecordFactory for that.
 *
 * @extends Factory<JobClusterRecord>
 */
class JobClusterRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'representative_listing_id' => SourceListing::factory(),
            'status' => ClusterStatus::Active,
            'first_seen_at' => '2026-12-11 12:00:00+00',
            'last_active_at' => '2026-12-11 12:00:00+00',
        ];
    }
}

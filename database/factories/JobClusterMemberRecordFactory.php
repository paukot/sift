<?php

namespace Database\Factories;

use App\Modules\Deduplication\Domain\DecisionType;
use App\Modules\Deduplication\Domain\DeduplicationVersions;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterMemberRecord;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A current exact membership of a fresh listing in a fresh cluster.
 *
 * @extends Factory<JobClusterMemberRecord>
 */
class JobClusterMemberRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cluster_id' => JobClusterRecord::factory(),
            'source_listing_id' => SourceListing::factory(),
            'decision_type' => DecisionType::Exact,
            'rule_version' => DeduplicationVersions::EXACT,
            'similarity_score' => null,
            'evidence' => [],
            'added_at' => '2026-12-11 12:00:00+00',
            'removed_at' => null,
        ];
    }
}

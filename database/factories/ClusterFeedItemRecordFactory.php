<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Matching\Domain\MatchingVersions;
use App\Modules\Matching\Domain\PostingFamily;
use App\Modules\Matching\Infrastructure\Models\ClusterFeedItemRecord;
use App\Modules\Matching\Infrastructure\Models\MatchEvaluationRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A feed row with its parts created on demand: a user, a cluster, a snapshot
 * and an evaluation. Override `user_id`, `cluster_id`, `score` and the dates to
 * build a specific feed; the referenced rows only have to exist. Unless given,
 * `seniority_codes` and `work_modes` hold just the primary seniority and work
 * mode, as the projection writes them for a single-valued vacancy.
 *
 * @extends Factory<ClusterFeedItemRecord>
 */
class ClusterFeedItemRecordFactory extends Factory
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
            'user_id' => User::factory(),
            'cluster_id' => JobClusterRecord::factory(),
            'representative_listing_id' => static fn (array $attributes): mixed => JobClusterRecord::query()->whereKey($attributes['cluster_id'])->value('representative_listing_id'),
            'representative_snapshot_id' => static fn (array $attributes): mixed => ListingSnapshot::factory()->create(['source_listing_id' => $attributes['representative_listing_id']])->id,
            'best_evaluation_id' => static fn (array $attributes): mixed => MatchEvaluationRecord::factory()->create(['snapshot_id' => $attributes['representative_snapshot_id']])->id,
            'preset_id' => static fn (array $attributes): mixed => MatchEvaluationRecord::query()->whereKey($attributes['best_evaluation_id'])->first()?->presetVersion?->preset_id,
            'preset_version_id' => static fn (array $attributes): mixed => MatchEvaluationRecord::query()->whereKey($attributes['best_evaluation_id'])->value('preset_version_id'),
            'preset_name' => 'PHP backend',
            'score' => 80,
            'published_at' => '2026-12-10 08:00:00+00',
            'first_seen_at' => '2026-12-11 12:00:00+00',
            'material_change_at' => null,
            'cluster_status' => 'active',
            'workflow_status' => 'new',
            'source_count' => 1,
            'source_codes' => ['just_join_it'],
            'title' => $title,
            'employer_name' => fake()->company(),
            'role_code' => 'backend',
            'seniority_code' => 'senior',
            'work_mode' => 'remote',
            'seniority_codes' => static fn (array $attributes): array => $attributes['seniority_code'] === null ? [] : [$attributes['seniority_code']],
            'work_modes' => static fn (array $attributes): array => $attributes['work_mode'] === null ? [] : [$attributes['work_mode']],
            'has_salary' => true,
            'salary_max_minor' => 2_800_000,
            'salary_currency' => 'PLN',
            'salary_period' => 'month',
            'technologies' => ['php', 'laravel'],
            'family_key' => static fn (array $attributes): string => PostingFamily::key((string) $attributes['cluster_id'], null, null, null),
            'open_until' => null,
            'projection_version' => MatchingVersions::FEED_PROJECTION,
            'projected_at' => '2026-12-15 12:00:00+00',
        ];
    }
}

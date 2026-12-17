<?php

namespace Database\Factories;

use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Matching\Domain\MatchingVersions;
use App\Modules\Matching\Infrastructure\Models\MatchEvaluationRecord;
use App\Modules\Matching\Infrastructure\Models\RolePresetVersionRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An eligible evaluation of a fresh snapshot against a fresh preset version. The
 * input hash is random, so it matches no real input.
 *
 * @extends Factory<MatchEvaluationRecord>
 */
class MatchEvaluationRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'snapshot_id' => ListingSnapshot::factory(),
            'source_listing_id' => static fn (array $attributes): mixed => ListingSnapshot::query()->whereKey($attributes['snapshot_id'])->value('source_listing_id'),
            'cluster_id' => null,
            'preset_version_id' => RolePresetVersionRecord::factory(),
            'evaluated_at' => '2026-12-15 12:00:00+00',
            'eligible' => true,
            'score' => 80,
            'hard_failures' => [],
            'component_scores' => [],
            'evidence' => [],
            'matcher_version' => MatchingVersions::MATCHER,
            'ranking_version' => MatchingVersions::RANKING,
            'dictionary_version' => 'core-3',
            'input_hash' => hash('sha256', (string) fake()->unique()->uuid()),
            'created_at' => '2026-12-15 12:00:00+00',
        ];
    }
}

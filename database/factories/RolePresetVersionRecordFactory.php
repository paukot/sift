<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Matching\Domain\MatchingVersions;
use App\Modules\Matching\Domain\PresetConfigurationParser;
use App\Modules\Matching\Infrastructure\Models\RolePresetRecord;
use App\Modules\Matching\Infrastructure\Models\RolePresetVersionRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RolePresetVersionRecord>
 */
class RolePresetVersionRecordFactory extends Factory
{
    /**
     * Define the model's default state. The configuration is a minimal valid
     * document, canonicalised through the real parser so its hash is genuine.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $configuration = (new PresetConfigurationParser)->parse([
            'name' => fake()->unique()->words(3, true),
            'roles' => ['backend'],
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ]);

        return [
            'preset_id' => RolePresetRecord::factory(),
            'version' => 1,
            'configuration' => $configuration->toCanonicalArray(),
            'configuration_hash' => $configuration->hash(),
            'matcher_version' => MatchingVersions::MATCHER,
            'ranking_version' => MatchingVersions::RANKING,
            'created_by' => User::factory(),
            'created_at' => now(),
            'activated_at' => null,
        ];
    }
}

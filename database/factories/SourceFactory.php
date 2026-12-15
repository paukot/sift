<?php

namespace Database\Factories;

use App\Modules\Sources\Domain\CircuitState;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Infrastructure\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Source>
 */
class SourceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $code = fake()->unique()->slug(2, false);

        return [
            'code' => str_replace('-', '_', $code),
            'name' => fake()->company(),
            'base_url' => 'https://'.str_replace('_', '-', $code).'.test',
            'enabled' => false,
            'health_status' => 'unknown',
            'policy_status' => SourcePolicyStatus::Unreviewed,
            'circuit_state' => CircuitState::Closed,
            'consecutive_failed_runs' => 0,
            'consecutive_parse_failure_runs' => 0,
            'consecutive_empty_runs' => 0,
            'has_discovered_listings' => false,
        ];
    }

    public function enabled(): static
    {
        return $this->state(['enabled' => true]);
    }
}

<?php

namespace Database\Factories;

use App\Modules\Taxonomy\Infrastructure\Models\TaxonomyVersionRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaxonomyVersionRecord>
 */
class TaxonomyVersionRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bundle' => 'core',
            'version' => fake()->unique()->numberBetween(1, 100000),
            'status' => TaxonomyVersionRecord::STATUS_RETIRED,
            'content_hash' => hash('sha256', fake()->unique()->uuid()),
            'notes' => null,
            'created_at' => now(),
            'activated_at' => null,
        ];
    }

    public function active(): static
    {
        return $this->state(['status' => TaxonomyVersionRecord::STATUS_ACTIVE, 'activated_at' => now()]);
    }
}

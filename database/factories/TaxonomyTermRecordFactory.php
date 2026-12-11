<?php

namespace Database\Factories;

use App\Modules\Taxonomy\Domain\TaxonomyType;
use App\Modules\Taxonomy\Infrastructure\Models\TaxonomyTermRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaxonomyTermRecord>
 */
class TaxonomyTermRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $code = fake()->unique()->slug(2);

        return [
            'type' => TaxonomyType::Technology,
            'code' => $code,
            'display_name' => ucfirst(str_replace('-', ' ', $code)),
            'parent_id' => null,
            'active' => true,
        ];
    }

    public function ofType(TaxonomyType $type): static
    {
        return $this->state(['type' => $type]);
    }

    public function inactive(): static
    {
        return $this->state(['active' => false]);
    }
}

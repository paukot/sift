<?php

namespace Database\Factories;

use App\Modules\Listings\Domain\EmployerLegalForm;
use App\Modules\Listings\Infrastructure\Models\Employer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employer>
 */
class EmployerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'canonical_name' => $name,
            'normalized_name' => mb_strtolower((string) preg_replace('/[^A-Za-z0-9]+/', ' ', $name)).' '.fake()->unique()->numberBetween(1, 1_000_000),
            'match_name' => fn (array $attributes): string => (new EmployerLegalForm)->matchName((string) $attributes['normalized_name']),
            'domain' => null,
            'country' => null,
            'is_agency' => null,
        ];
    }

    public function agency(): static
    {
        return $this->state(['is_agency' => true]);
    }
}

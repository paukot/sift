<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Listings\Domain\EmployerLegalForm;
use App\Modules\Workflow\Infrastructure\Models\EmployerBlockRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployerBlockRecord>
 */
class EmployerBlockRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = 'Company '.fake()->unique()->numberBetween(1, 1_000_000);

        return [
            'user_id' => User::factory(),
            'tenant_id' => fn (array $attributes): string => User::query()->findOrFail($attributes['user_id'])->tenant_id,
            'employer_id' => null,
            'normalized_name' => mb_strtolower($name),
            'match_name' => fn (array $attributes): string => (new EmployerLegalForm)->matchName((string) $attributes['normalized_name']),
            'display_name' => $name,
            'reason' => null,
        ];
    }
}

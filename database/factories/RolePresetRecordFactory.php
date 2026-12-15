<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Matching\Infrastructure\Models\RolePresetRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RolePresetRecord>
 */
class RolePresetRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'owner_user_id' => User::factory(),
            'tenant_id' => fn (array $attributes): string => User::query()->findOrFail($attributes['owner_user_id'])->tenant_id,
            'name' => fake()->unique()->words(3, true),
            'description' => null,
            'enabled' => true,
            'priority' => 100,
            'active_version_id' => null,
        ];
    }
}

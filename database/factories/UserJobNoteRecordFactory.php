<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Workflow\Infrastructure\Models\UserJobNoteRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A note on a fresh cluster.
 *
 * @extends Factory<UserJobNoteRecord>
 */
class UserJobNoteRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'cluster_id' => JobClusterRecord::factory(),
            'body' => fake()->sentence(),
        ];
    }
}

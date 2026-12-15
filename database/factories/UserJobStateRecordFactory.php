<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Workflow\Infrastructure\Models\UserJobStateRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An untouched state for a fresh user and cluster. Override `user_id`,
 * `cluster_id` and `status` for a specific one.
 *
 * @extends Factory<UserJobStateRecord>
 */
class UserJobStateRecordFactory extends Factory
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
            'status' => 'new',
        ];
    }
}

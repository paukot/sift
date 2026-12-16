<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Workflow\Infrastructure\Models\ExternalApplicationRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExternalApplicationRecord>
 */
class ExternalApplicationRecordFactory extends Factory
{
    protected $model = ExternalApplicationRecord::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'company' => fake()->company(),
            'title' => fake()->jobTitle(),
            'url' => null,
            'applied_on' => '2026-12-01',
            'status' => 'applied',
            'channel' => null,
            'follow_up_on' => null,
            'next_action' => null,
            'notes' => null,
        ];
    }
}

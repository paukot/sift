<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Workflow\Infrastructure\Models\TagRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A tag of a fresh user.
 *
 * @extends Factory<TagRecord>
 */
class TagRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->word();

        return [
            'user_id' => User::factory(),
            'name' => $name,
            'name_key' => mb_strtolower($name),
        ];
    }
}

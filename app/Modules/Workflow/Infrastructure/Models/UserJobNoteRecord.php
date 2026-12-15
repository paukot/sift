<?php

namespace App\Modules\Workflow\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Database\Factories\UserJobNoteRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A private note on a vacancy.
 *
 * @property string $id
 * @property string $user_id
 * @property string $cluster_id
 * @property string $body
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['user_id', 'cluster_id', 'body'])]
#[UseFactory(UserJobNoteRecordFactory::class)]
class UserJobNoteRecord extends Model
{
    /** @use HasFactory<UserJobNoteRecordFactory> */
    use HasFactory, HasUuids;

    protected $table = 'user_job_notes';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}

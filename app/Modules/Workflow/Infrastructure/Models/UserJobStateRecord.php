<?php

namespace App\Modules\Workflow\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Database\Factories\UserJobStateRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The current private state of one vacancy for one user.
 *
 * @property string $id
 * @property string $user_id
 * @property string $cluster_id
 * @property string $status
 * @property string|null $applied_listing_id
 * @property CarbonImmutable|null $saved_at
 * @property CarbonImmutable|null $applied_at
 * @property CarbonImmutable|null $dismissed_at
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $follow_up_on
 * @property string|null $next_action
 * @property string|null $cv_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['user_id', 'cluster_id', 'status', 'applied_listing_id', 'saved_at', 'applied_at', 'dismissed_at', 'archived_at', 'follow_up_on', 'next_action', 'cv_id'])]
#[UseFactory(UserJobStateRecordFactory::class)]
class UserJobStateRecord extends Model
{
    /** @use HasFactory<UserJobStateRecordFactory> */
    use HasFactory, HasUuids;

    protected $table = 'user_job_states';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'saved_at' => 'immutable_datetime',
            'applied_at' => 'immutable_datetime',
            'dismissed_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'follow_up_on' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}

<?php

namespace App\Modules\Workflow\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One immutable entry of a vacancy's status timeline. The database refuses
 * updates and direct deletes.
 *
 * @property string $id
 * @property string $user_id
 * @property string $cluster_id
 * @property string $old_status
 * @property string $new_status
 * @property string $origin
 * @property string|null $reason
 * @property CarbonImmutable $occurred_at
 */
#[Fillable(['user_id', 'cluster_id', 'old_status', 'new_status', 'origin', 'reason', 'occurred_at'])]
class UserJobStateEventRecord extends Model
{
    use HasUuids;

    protected $table = 'user_job_state_events';

    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime'];
    }
}

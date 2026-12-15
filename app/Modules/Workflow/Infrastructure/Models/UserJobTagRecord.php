<?php

namespace App\Modules\Workflow\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A tag on a vacancy.
 *
 * @property string $id
 * @property string $user_id
 * @property string $cluster_id
 * @property string $tag_id
 * @property CarbonImmutable $created_at
 */
#[Fillable(['user_id', 'cluster_id', 'tag_id', 'created_at'])]
class UserJobTagRecord extends Model
{
    use HasUuids;

    protected $table = 'user_job_tags';

    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}

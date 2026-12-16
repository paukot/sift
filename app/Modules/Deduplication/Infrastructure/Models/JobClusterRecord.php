<?php

namespace App\Modules\Deduplication\Infrastructure\Models;

use App\Modules\Deduplication\Domain\ClusterStatus;
use Carbon\CarbonImmutable;
use Database\Factories\JobClusterRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One deduplicated vacancy.
 *
 * @property string $id
 * @property string $representative_listing_id
 * @property ClusterStatus $status
 * @property CarbonImmutable $first_seen_at
 * @property CarbonImmutable $last_active_at
 * @property string|null $merged_into_cluster_id
 * @property CarbonImmutable|null $merged_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['representative_listing_id', 'status', 'first_seen_at', 'last_active_at', 'merged_into_cluster_id', 'merged_at'])]
#[UseFactory(JobClusterRecordFactory::class)]
class JobClusterRecord extends Model
{
    /** @use HasFactory<JobClusterRecordFactory> */
    use HasFactory, HasUuids;

    protected $table = 'job_clusters';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ClusterStatus::class,
            'first_seen_at' => 'immutable_datetime',
            'last_active_at' => 'immutable_datetime',
            'merged_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<JobClusterMemberRecord, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(JobClusterMemberRecord::class, 'cluster_id');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_cluster_id');
    }
}

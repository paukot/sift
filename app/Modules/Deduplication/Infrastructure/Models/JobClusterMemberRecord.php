<?php

namespace App\Modules\Deduplication\Infrastructure\Models;

use App\Modules\Deduplication\Domain\DecisionType;
use Carbon\CarbonImmutable;
use Database\Factories\JobClusterMemberRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A source listing's membership of a cluster. `removed_at` is null while the
 * membership is current.
 *
 * @property string $id
 * @property string $cluster_id
 * @property string $source_listing_id
 * @property DecisionType $decision_type
 * @property string $rule_version
 * @property int|null $similarity_score
 * @property array<string, mixed> $evidence
 * @property CarbonImmutable $added_at
 * @property CarbonImmutable|null $removed_at
 */
#[Fillable(['cluster_id', 'source_listing_id', 'decision_type', 'rule_version', 'similarity_score', 'evidence', 'added_at', 'removed_at'])]
#[UseFactory(JobClusterMemberRecordFactory::class)]
class JobClusterMemberRecord extends Model
{
    /** @use HasFactory<JobClusterMemberRecordFactory> */
    use HasFactory, HasUuids;

    protected $table = 'job_cluster_members';

    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'decision_type' => DecisionType::class,
            'similarity_score' => 'integer',
            'evidence' => 'array',
            'added_at' => 'immutable_datetime',
            'removed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<JobClusterRecord, $this>
     */
    public function cluster(): BelongsTo
    {
        return $this->belongsTo(JobClusterRecord::class, 'cluster_id');
    }
}

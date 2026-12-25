<?php

namespace App\Modules\Matching\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ClusterFeedItemRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One row of a user's personal feed: the read model of a cluster.
 *
 * @property string $id
 * @property string $user_id
 * @property string $cluster_id
 * @property string $representative_listing_id
 * @property string $representative_snapshot_id
 * @property string $best_evaluation_id
 * @property string $preset_id
 * @property string $preset_version_id
 * @property string $preset_name
 * @property int $score
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable $first_seen_at
 * @property CarbonImmutable|null $material_change_at
 * @property string $cluster_status
 * @property string $workflow_status
 * @property int $source_count
 * @property list<string> $source_codes
 * @property string $title
 * @property string|null $employer_name
 * @property string|null $employer_id
 * @property string|null $role_code
 * @property string|null $seniority_code
 * @property string|null $work_mode
 * @property bool $has_salary
 * @property int|null $salary_max_minor
 * @property string|null $salary_currency
 * @property string|null $salary_period
 * @property list<string> $technologies
 * @property list<string> $cities
 * @property list<string> $contract_types
 * @property list<string> $seniority_codes
 * @property list<string> $work_modes
 * @property string $family_key the postings of one company under one title share it
 * @property CarbonImmutable|null $open_until when the last live listing expires, null when that is not known
 * @property string $projection_version
 * @property CarbonImmutable $projected_at
 */
#[Fillable(['user_id', 'cluster_id', 'representative_listing_id', 'representative_snapshot_id', 'best_evaluation_id', 'preset_id', 'preset_version_id', 'preset_name', 'score', 'published_at', 'first_seen_at', 'material_change_at', 'cluster_status', 'workflow_status', 'source_count', 'source_codes', 'title', 'employer_name', 'employer_id', 'role_code', 'seniority_code', 'work_mode', 'has_salary', 'salary_max_minor', 'salary_currency', 'salary_period', 'technologies', 'cities', 'contract_types', 'seniority_codes', 'work_modes', 'family_key', 'open_until', 'projection_version', 'projected_at'])]
#[UseFactory(ClusterFeedItemRecordFactory::class)]
class ClusterFeedItemRecord extends Model
{
    /** @use HasFactory<ClusterFeedItemRecordFactory> */
    use HasFactory, HasUuids;

    protected $table = 'cluster_feed_items';

    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'published_at' => 'immutable_datetime',
            'first_seen_at' => 'immutable_datetime',
            'material_change_at' => 'immutable_datetime',
            'source_count' => 'integer',
            'source_codes' => 'array',
            'has_salary' => 'boolean',
            'salary_max_minor' => 'integer',
            'technologies' => 'array',
            'cities' => 'array',
            'contract_types' => 'array',
            'seniority_codes' => 'array',
            'work_modes' => 'array',
            'open_until' => 'immutable_datetime',
            'projected_at' => 'immutable_datetime',
        ];
    }
}

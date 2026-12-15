<?php

namespace App\Modules\Matching\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Database\Factories\MatchEvaluationRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The stored outcome of one snapshot against one preset version at one
 * evaluation time. A database trigger refuses deletes and every update except
 * the cluster assignment.
 *
 * @property string $id
 * @property string $source_listing_id
 * @property string $snapshot_id
 * @property string|null $cluster_id
 * @property string $preset_version_id
 * @property CarbonImmutable $evaluated_at
 * @property bool $eligible
 * @property int $score
 * @property list<array<string, mixed>> $hard_failures
 * @property list<array<string, mixed>> $component_scores
 * @property array<string, mixed> $evidence
 * @property string $matcher_version
 * @property string $ranking_version
 * @property string $dictionary_version
 * @property string $input_hash
 * @property CarbonImmutable $created_at
 */
#[Fillable(['source_listing_id', 'snapshot_id', 'cluster_id', 'preset_version_id', 'evaluated_at', 'eligible', 'score', 'hard_failures', 'component_scores', 'evidence', 'matcher_version', 'ranking_version', 'dictionary_version', 'input_hash', 'created_at'])]
#[UseFactory(MatchEvaluationRecordFactory::class)]
class MatchEvaluationRecord extends Model
{
    /** @use HasFactory<MatchEvaluationRecordFactory> */
    use HasFactory, HasUuids;

    protected $table = 'match_evaluations';

    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'evaluated_at' => 'immutable_datetime',
            'eligible' => 'boolean',
            'score' => 'integer',
            'hard_failures' => 'array',
            'component_scores' => 'array',
            'evidence' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<RolePresetVersionRecord, $this>
     */
    public function presetVersion(): BelongsTo
    {
        return $this->belongsTo(RolePresetVersionRecord::class, 'preset_version_id');
    }
}

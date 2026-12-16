<?php

namespace App\Modules\Deduplication\Infrastructure\Models;

use App\Modules\Deduplication\Domain\CandidateDecision;
use App\Modules\Deduplication\Domain\CandidateUserDecision;
use Carbon\CarbonImmutable;
use Database\Factories\DedupCandidateRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A scored candidate pair of source listings from different sources.
 *
 * @property string $id
 * @property string $left_listing_id
 * @property string $right_listing_id
 * @property string $rule_version
 * @property string $input_hash
 * @property int $score
 * @property CandidateDecision $proposed_decision
 * @property array<string, mixed> $evidence
 * @property CandidateUserDecision|null $user_decision
 * @property string|null $decided_by_user_id
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'left_listing_id',
    'right_listing_id',
    'rule_version',
    'input_hash',
    'score',
    'proposed_decision',
    'evidence',
    'user_decision',
    'decided_by_user_id',
    'decided_at',
])]
#[UseFactory(DedupCandidateRecordFactory::class)]
class DedupCandidateRecord extends Model
{
    /** @use HasFactory<DedupCandidateRecordFactory> */
    use HasFactory, HasUuids;

    protected $table = 'dedup_candidates';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'proposed_decision' => CandidateDecision::class,
            'evidence' => 'array',
            'user_decision' => CandidateUserDecision::class,
            'decided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}

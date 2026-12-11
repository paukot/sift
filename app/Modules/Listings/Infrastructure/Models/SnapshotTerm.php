<?php

namespace App\Modules\Listings\Infrastructure\Models;

use App\Modules\Listings\Domain\TermRelation;
use App\Modules\Listings\Domain\TermRequirement;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A taxonomy term a snapshot is related to (a skill, a location, a contract),
 * with the confidence and evidence the normalizer reported. The term is
 * referenced by id only: Listings does not import the Taxonomy infrastructure.
 *
 * @property string $id
 * @property string $snapshot_id
 * @property string $term_id
 * @property TermRelation $relation
 * @property TermRequirement $requirement
 * @property int $confidence
 * @property array<string, mixed> $evidence
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['snapshot_id', 'term_id', 'relation', 'requirement', 'confidence', 'evidence'])]
class SnapshotTerm extends Model
{
    use HasUuids;

    protected $table = 'snapshot_terms';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'relation' => TermRelation::class,
            'requirement' => TermRequirement::class,
            'confidence' => 'integer',
            'evidence' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<ListingSnapshot, $this>
     */
    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(ListingSnapshot::class, 'snapshot_id');
    }
}

<?php

namespace App\Modules\Deduplication\Infrastructure\Models;

use App\Modules\Deduplication\Domain\OverrideKind;
use Carbon\CarbonImmutable;
use Database\Factories\DedupOverrideRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Owner override marking a pair of listings as permanently SAME or DIFFERENT.
 *
 * @property string $id
 * @property string $user_id
 * @property string $left_listing_id
 * @property string $right_listing_id
 * @property OverrideKind $kind
 * @property string $reason
 * @property array<string, mixed> $prior_evidence
 * @property CarbonImmutable|null $superseded_at
 * @property CarbonImmutable $created_at
 */
#[Fillable([
    'user_id',
    'left_listing_id',
    'right_listing_id',
    'kind',
    'reason',
    'prior_evidence',
    'superseded_at',
    'created_at',
])]
#[UseFactory(DedupOverrideRecordFactory::class)]
class DedupOverrideRecord extends Model
{
    /** @use HasFactory<DedupOverrideRecordFactory> */
    use HasFactory, HasUuids;

    protected $table = 'dedup_overrides';

    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => OverrideKind::class,
            'prior_evidence' => 'array',
            'superseded_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}

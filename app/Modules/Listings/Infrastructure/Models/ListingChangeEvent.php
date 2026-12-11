<?php

namespace App\Modules\Listings\Infrastructure\Models;

use App\Modules\Listings\Domain\ChangeField;
use App\Modules\Listings\Domain\ChangeMateriality;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One field that differs between two consecutive snapshots of a listing.
 * Append-only history.
 *
 * @property string $id
 * @property string $source_listing_id
 * @property string|null $old_snapshot_id
 * @property string $new_snapshot_id
 * @property ChangeField $field_code
 * @property mixed $old_value
 * @property mixed $new_value
 * @property ChangeMateriality $materiality
 * @property CarbonImmutable $detected_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'source_listing_id', 'old_snapshot_id', 'new_snapshot_id', 'field_code', 'old_value', 'new_value', 'materiality',
    'detected_at',
])]
class ListingChangeEvent extends Model
{
    use HasUuids;

    protected $table = 'listing_change_events';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'field_code' => ChangeField::class,
            'old_value' => 'json',
            'new_value' => 'json',
            'materiality' => ChangeMateriality::class,
            'detected_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<SourceListing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(SourceListing::class, 'source_listing_id');
    }
}

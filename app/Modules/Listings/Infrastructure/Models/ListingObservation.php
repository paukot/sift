<?php

namespace App\Modules\Listings\Infrastructure\Models;

use App\Modules\Listings\Domain\ObservationKind;
use App\Modules\Listings\Domain\ObservationResult;
use Carbon\CarbonImmutable;
use Database\Factories\ListingObservationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One check of one listing in one run. Unique by (listing, run, kind), so a
 * replay cannot add a second row. The run is referenced by id only: Listings
 * does not import the Ingestion module.
 *
 * @property string $id
 * @property string $source_listing_id
 * @property string $ingestion_run_id
 * @property ObservationKind $kind
 * @property CarbonImmutable $observed_at
 * @property ObservationResult $result
 * @property string|null $content_hash
 * @property string|null $snapshot_id
 * @property int|null $http_status
 * @property string|null $availability_signal
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'source_listing_id', 'ingestion_run_id', 'kind', 'observed_at', 'result', 'content_hash', 'snapshot_id', 'http_status',
    'availability_signal',
])]
#[UseFactory(ListingObservationFactory::class)]
class ListingObservation extends Model
{
    /** @use HasFactory<ListingObservationFactory> */
    use HasFactory, HasUuids;

    protected $table = 'listing_observations';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ObservationKind::class,
            'result' => ObservationResult::class,
            'observed_at' => 'immutable_datetime',
            'http_status' => 'integer',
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

    /**
     * @return BelongsTo<ListingSnapshot, $this>
     */
    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(ListingSnapshot::class, 'snapshot_id');
    }
}

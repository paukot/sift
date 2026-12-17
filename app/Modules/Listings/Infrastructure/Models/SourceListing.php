<?php

namespace App\Modules\Listings\Infrastructure\Models;

use App\Modules\Listings\Domain\LifecycleStatus;
use Carbon\CarbonImmutable;
use Database\Factories\SourceListingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The durable identity of one listing on one source. Content lives in
 * snapshots; this row carries the lifecycle and the check timestamps. The
 * source is referenced by id only: Listings does not import the Sources module.
 *
 * @property string $id
 * @property string $source_id
 * @property string $external_id
 * @property string $canonical_url
 * @property string|null $employer_id
 * @property string|null $current_snapshot_id
 * @property LifecycleStatus $lifecycle_status
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable $first_seen_at
 * @property CarbonImmutable $last_seen_at
 * @property CarbonImmutable|null $last_checked_at
 * @property CarbonImmutable|null $last_detail_fetched_at
 * @property string|null $list_fingerprint
 * @property int $missing_run_count
 * @property CarbonImmutable|null $removed_at
 * @property CarbonImmutable|null $reactivated_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'source_id', 'external_id', 'canonical_url', 'employer_id', 'current_snapshot_id', 'lifecycle_status', 'published_at',
    'expires_at', 'first_seen_at', 'last_seen_at', 'last_checked_at', 'last_detail_fetched_at', 'list_fingerprint', 'missing_run_count',
    'removed_at', 'reactivated_at',
])]
#[UseFactory(SourceListingFactory::class)]
class SourceListing extends Model
{
    /** @use HasFactory<SourceListingFactory> */
    use HasFactory, HasUuids;

    protected $table = 'source_listings';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'lifecycle_status' => LifecycleStatus::class,
            'published_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'first_seen_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'last_checked_at' => 'immutable_datetime',
            'last_detail_fetched_at' => 'immutable_datetime',
            'missing_run_count' => 'integer',
            'removed_at' => 'immutable_datetime',
            'reactivated_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Employer, $this>
     */
    public function employer(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'employer_id');
    }

    /**
     * @return BelongsTo<ListingSnapshot, $this>
     */
    public function currentSnapshot(): BelongsTo
    {
        return $this->belongsTo(ListingSnapshot::class, 'current_snapshot_id');
    }

    /**
     * @return HasMany<ListingSnapshot, $this>
     */
    public function snapshots(): HasMany
    {
        return $this->hasMany(ListingSnapshot::class, 'source_listing_id')->orderBy('snapshot_number');
    }

    /**
     * @return HasMany<ListingObservation, $this>
     */
    public function observations(): HasMany
    {
        return $this->hasMany(ListingObservation::class, 'source_listing_id')->orderBy('observed_at');
    }

    /**
     * @return HasMany<ListingChangeEvent, $this>
     */
    public function changeEvents(): HasMany
    {
        return $this->hasMany(ListingChangeEvent::class, 'source_listing_id')->orderBy('detected_at');
    }

    /**
     * @return HasMany<SourceStatusEvent, $this>
     */
    public function statusEvents(): HasMany
    {
        return $this->hasMany(SourceStatusEvent::class, 'source_listing_id')->orderBy('occurred_at');
    }
}

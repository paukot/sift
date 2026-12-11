<?php

namespace App\Modules\Listings\Infrastructure\Models;

use App\Modules\Listings\Domain\LifecycleStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One lifecycle transition of a listing and why it happened. Append-only.
 *
 * @property string $id
 * @property string $source_listing_id
 * @property LifecycleStatus|null $from_status
 * @property LifecycleStatus $to_status
 * @property string $reason_code
 * @property string|null $ingestion_run_id
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['source_listing_id', 'from_status', 'to_status', 'reason_code', 'ingestion_run_id', 'occurred_at'])]
class SourceStatusEvent extends Model
{
    use HasUuids;

    protected $table = 'source_status_events';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_status' => LifecycleStatus::class,
            'to_status' => LifecycleStatus::class,
            'occurred_at' => 'immutable_datetime',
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

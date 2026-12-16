<?php

namespace App\Modules\Deduplication\Infrastructure\Models;

use App\Modules\Deduplication\Domain\BlockingKeyKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Persisted blocking key for cross-source candidate lookup.
 *
 * @property string $id
 * @property string $source_listing_id
 * @property string $snapshot_id
 * @property string $source_id
 * @property string $version
 * @property BlockingKeyKind $key_kind
 * @property string $key_hash
 * @property CarbonImmutable $created_at
 */
#[Fillable([
    'source_listing_id',
    'snapshot_id',
    'source_id',
    'version',
    'key_kind',
    'key_hash',
    'created_at',
])]
class ListingBlockingKeyRecord extends Model
{
    use HasUuids;

    protected $table = 'listing_blocking_keys';

    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'key_kind' => BlockingKeyKind::class,
            'created_at' => 'immutable_datetime',
        ];
    }
}

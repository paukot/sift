<?php

namespace App\Modules\Taxonomy\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TaxonomyVersionRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One materialised version of a dictionary bundle. At most one version per
 * bundle is active; the database enforces it with a partial unique index.
 * Shared market data: no tenant.
 *
 * @property string $id
 * @property string $bundle
 * @property int $version
 * @property string $status draft, active or retired
 * @property string $content_hash
 * @property string|null $notes
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $activated_at
 */
#[Fillable(['bundle', 'version', 'status', 'content_hash', 'notes', 'created_at', 'activated_at'])]
#[UseFactory(TaxonomyVersionRecordFactory::class)]
class TaxonomyVersionRecord extends Model
{
    /** @use HasFactory<TaxonomyVersionRecordFactory> */
    use HasFactory, HasUuids;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_RETIRED = 'retired';

    protected $table = 'taxonomy_versions';

    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'created_at' => 'immutable_datetime',
            'activated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<TaxonomyAliasRecord, $this>
     */
    public function aliases(): HasMany
    {
        return $this->hasMany(TaxonomyAliasRecord::class, 'version_id');
    }
}

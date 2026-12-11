<?php

namespace App\Modules\Taxonomy\Infrastructure\Models;

use App\Modules\Taxonomy\Domain\TaxonomyType;
use Carbon\CarbonImmutable;
use Database\Factories\TaxonomyTermRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A canonical term, unique by (type, code) and stable across dictionary
 * versions. A term a later dictionary drops is deactivated, never deleted.
 * Shared market data: no tenant.
 *
 * @property string $id
 * @property TaxonomyType $type
 * @property string $code
 * @property string $display_name
 * @property string|null $parent_id
 * @property bool $active
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['type', 'code', 'display_name', 'parent_id', 'active'])]
#[UseFactory(TaxonomyTermRecordFactory::class)]
class TaxonomyTermRecord extends Model
{
    /** @use HasFactory<TaxonomyTermRecordFactory> */
    use HasFactory, HasUuids;

    protected $table = 'taxonomy_terms';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TaxonomyType::class,
            'active' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<TaxonomyTermRecord, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<TaxonomyAliasRecord, $this>
     */
    public function aliases(): HasMany
    {
        return $this->hasMany(TaxonomyAliasRecord::class, 'term_id');
    }
}

<?php

namespace App\Modules\Taxonomy\Infrastructure\Models;

use App\Modules\Taxonomy\Domain\AliasLanguage;
use App\Modules\Taxonomy\Domain\MatchContext;
use App\Modules\Taxonomy\Domain\MatchMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An alias of one term in one dictionary version. Rewritten for every new
 * version, never edited in place. Shared market data: no tenant.
 *
 * @property string $id
 * @property string $term_id
 * @property string $version_id
 * @property string $alias
 * @property string $normalized_alias
 * @property AliasLanguage $language
 * @property MatchMode $match_mode
 * @property MatchContext|null $context
 * @property string|null $source_scope
 * @property int $confidence
 */
#[Fillable(['term_id', 'version_id', 'alias', 'normalized_alias', 'language', 'match_mode', 'context', 'source_scope', 'confidence'])]
class TaxonomyAliasRecord extends Model
{
    use HasUuids;

    protected $table = 'taxonomy_aliases';

    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'language' => AliasLanguage::class,
            'match_mode' => MatchMode::class,
            'context' => MatchContext::class,
            'confidence' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<TaxonomyTermRecord, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(TaxonomyTermRecord::class, 'term_id');
    }

    /**
     * @return BelongsTo<TaxonomyVersionRecord, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(TaxonomyVersionRecord::class, 'version_id');
    }
}

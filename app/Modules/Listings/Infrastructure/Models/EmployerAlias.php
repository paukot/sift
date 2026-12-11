<?php

namespace App\Modules\Listings\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How one source spelled an employer name. Unique by (source, normalized
 * alias). The source is referenced by id only: Listings does not import the
 * Sources module.
 *
 * @property string $id
 * @property string $employer_id
 * @property string $source_id
 * @property string $alias
 * @property string $normalized_alias
 * @property int $confidence
 * @property bool $verified_by_user
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['employer_id', 'source_id', 'alias', 'normalized_alias', 'confidence', 'verified_by_user'])]
class EmployerAlias extends Model
{
    use HasUuids;

    protected $table = 'employer_aliases';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'confidence' => 'integer',
            'verified_by_user' => 'boolean',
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
}

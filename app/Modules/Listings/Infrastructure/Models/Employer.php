<?php

namespace App\Modules\Listings\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Database\Factories\EmployerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A hiring company, shared across sources and unique by its normalized name.
 * Shared market data: no tenant.
 *
 * @property string $id
 * @property string $canonical_name
 * @property string $normalized_name
 * @property string $match_name the normalized name without its legal form, not unique
 * @property string|null $domain
 * @property string|null $country
 * @property bool|null $is_agency
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['canonical_name', 'normalized_name', 'match_name', 'domain', 'country', 'is_agency'])]
#[UseFactory(EmployerFactory::class)]
class Employer extends Model
{
    /** @use HasFactory<EmployerFactory> */
    use HasFactory, HasUuids;

    protected $table = 'employers';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_agency' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<EmployerAlias, $this>
     */
    public function aliases(): HasMany
    {
        return $this->hasMany(EmployerAlias::class, 'employer_id');
    }

    /**
     * @return HasMany<SourceListing, $this>
     */
    public function listings(): HasMany
    {
        return $this->hasMany(SourceListing::class, 'employer_id');
    }
}

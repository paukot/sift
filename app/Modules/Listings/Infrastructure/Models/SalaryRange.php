<?php

namespace App\Modules\Listings\Infrastructure\Models;

use App\Modules\Listings\Domain\SalaryPeriod;
use App\Modules\Listings\Domain\TaxBasis;
use Carbon\CarbonImmutable;
use Database\Factories\SalaryRangeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One contract-specific advertised range of a snapshot. Amounts are integer
 * minor units (grosz, cent): never floats, never merged across tax bases.
 *
 * @property string $id
 * @property string $snapshot_id
 * @property string|null $contract_term_id
 * @property string|null $contract_label
 * @property int|null $amount_min_minor
 * @property int|null $amount_max_minor
 * @property string $currency
 * @property SalaryPeriod $period
 * @property TaxBasis $tax_basis
 * @property bool $is_explicit
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'snapshot_id', 'contract_term_id', 'contract_label', 'amount_min_minor', 'amount_max_minor', 'currency', 'period',
    'tax_basis', 'is_explicit',
])]
#[UseFactory(SalaryRangeFactory::class)]
class SalaryRange extends Model
{
    /** @use HasFactory<SalaryRangeFactory> */
    use HasFactory, HasUuids;

    protected $table = 'salary_ranges';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_min_minor' => 'integer',
            'amount_max_minor' => 'integer',
            'period' => SalaryPeriod::class,
            'tax_basis' => TaxBasis::class,
            'is_explicit' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<ListingSnapshot, $this>
     */
    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(ListingSnapshot::class, 'snapshot_id');
    }
}

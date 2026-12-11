<?php

namespace Database\Factories;

use App\Modules\Listings\Domain\SalaryPeriod;
use App\Modules\Listings\Domain\TaxBasis;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SalaryRange;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds an explicit monthly net-plus-VAT PLN range. Amounts are minor units.
 *
 * @extends Factory<SalaryRange>
 */
class SalaryRangeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'snapshot_id' => ListingSnapshot::factory(),
            'contract_term_id' => null,
            'contract_label' => 'B2B',
            'amount_min_minor' => 1_500_000,
            'amount_max_minor' => 2_000_000,
            'currency' => 'PLN',
            'period' => SalaryPeriod::Month,
            'tax_basis' => TaxBasis::NetPlusVat,
            'is_explicit' => true,
        ];
    }

    public function inferred(): static
    {
        return $this->state(['is_explicit' => false]);
    }
}

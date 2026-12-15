<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\SalaryPeriod;
use App\Modules\Listings\Domain\TaxBasis;

/**
 * Salary range summary with integer minor units and full tax/period context.
 */
final readonly class SalaryRangeSummary
{
    public function __construct(
        public string $id,
        public ?string $contractTermId,
        public ?string $contractLabel,
        public ?int $amountMinMinor,
        public ?int $amountMaxMinor,
        public string $currency,
        public SalaryPeriod $period,
        public TaxBasis $taxBasis,
        public bool $isExplicit,
    ) {}
}

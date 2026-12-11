<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\SalaryPeriod;
use App\Modules\Listings\Domain\TaxBasis;

/**
 * A salary_ranges row to insert, with the contract already resolved to a term
 * id when the dictionary knows it.
 */
final readonly class NewSalaryRange
{
    public function __construct(
        public ?string $contractTermId,
        public ?string $contractLabel,
        public ?int $minMinor,
        public ?int $maxMinor,
        public string $currency,
        public SalaryPeriod $period,
        public TaxBasis $taxBasis,
        public bool $isExplicit,
    ) {}
}

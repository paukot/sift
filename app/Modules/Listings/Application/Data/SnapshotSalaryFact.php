<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\SalaryPeriod;
use App\Modules\Listings\Domain\TaxBasis;

/**
 * One stored salary range of a snapshot, in integer minor units, with the id of
 * its contract term when the source named one.
 */
final readonly class SnapshotSalaryFact
{
    public function __construct(
        public ?int $minMinor,
        public ?int $maxMinor,
        public string $currency,
        public SalaryPeriod $period,
        public TaxBasis $taxBasis,
        public ?string $contractTermId,
    ) {}
}

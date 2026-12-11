<?php

namespace App\Modules\Listings\Application\Data;

use App\Modules\Listings\Domain\SalaryPeriod;
use App\Modules\Listings\Domain\TaxBasis;
use InvalidArgumentException;

/**
 * One advertised range for one contract type. Amounts are integer minor units
 * (grosz, cent) and never floats; either bound may be absent for an open range.
 * `isExplicit` is false when the range was inferred rather than published.
 */
final readonly class ObservedSalary
{
    public function __construct(
        public ?int $minMinor,
        public ?int $maxMinor,
        public string $currency,
        public SalaryPeriod $period = SalaryPeriod::Unknown,
        public TaxBasis $taxBasis = TaxBasis::Unspecified,
        public bool $isExplicit = true,
        public ?string $contractCode = null,
        public ?string $contractLabel = null,
    ) {
        if ($minMinor === null && $maxMinor === null) {
            throw new InvalidArgumentException('A salary needs a minimum or a maximum amount.');
        }

        if (($minMinor !== null && $minMinor < 0) || ($maxMinor !== null && $maxMinor < 0)) {
            throw new InvalidArgumentException('Salary amounts cannot be negative.');
        }

        if ($minMinor !== null && $maxMinor !== null && $minMinor > $maxMinor) {
            throw new InvalidArgumentException('The salary minimum cannot exceed the maximum.');
        }

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('The salary currency must be a three-letter uppercase ISO code.');
        }
    }
}

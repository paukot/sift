<?php

namespace App\Modules\Matching\Application\Data;

/**
 * A published salary with everything needed to compare it only with like.
 */
final readonly class SalaryContextView
{
    public function __construct(
        public ?string $contractLabel,
        public ?int $minMinor,
        public ?int $maxMinor,
        public string $currency,
        public string $period,
        public string $taxBasis,
        public bool $isExplicit,
    ) {}
}

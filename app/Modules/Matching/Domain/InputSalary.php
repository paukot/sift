<?php

namespace App\Modules\Matching\Domain;

/**
 * One advertised salary range in integer minor units (grosz, cent). Either bound
 * may be missing, never both.
 */
final readonly class InputSalary
{
    public function __construct(
        public ?int $minMinor,
        public ?int $maxMinor,
        public string $currency,
        public string $period,
        public string $taxBasis,
        public ?string $contractCode,
    ) {}

    /**
     * The highest amount the listing says it may pay: the upper bound, or the
     * lower bound when the range is open-ended.
     */
    public function upperBoundMinor(): int
    {
        return $this->maxMinor ?? $this->minMinor ?? 0;
    }
}

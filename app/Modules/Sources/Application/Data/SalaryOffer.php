<?php

namespace App\Modules\Sources\Application\Data;

/**
 * One advertised salary range as the board published it, for one contract
 * type. Amounts are integer minor units (grosz, cent), never floats; either
 * bound may be absent for an open range. ListingCandidate validates the offer
 * and reports a machine-readable reason when it is unusable.
 *
 * `period` is hour, day, month, year or unknown. `taxBasis` is gross, net,
 * net_plus_vat or unspecified: a board that does not say keeps unspecified and
 * nothing is guessed. `explicit` is false when the range was inferred and not
 * published. `contractLabel` is the board's own contract label for this range
 * (for example "B2B"), mapped to a canonical contract by Ingestion.
 */
final readonly class SalaryOffer
{
    public const PERIODS = ['hour', 'day', 'month', 'year', 'unknown'];

    public const TAX_BASES = ['gross', 'net', 'net_plus_vat', 'unspecified'];

    public function __construct(
        public ?int $minMinor,
        public ?int $maxMinor,
        public string $currency,
        public string $period = 'unknown',
        public string $taxBasis = 'unspecified',
        public bool $explicit = true,
        public ?string $contractLabel = null,
    ) {}
}

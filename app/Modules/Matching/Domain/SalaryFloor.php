<?php

namespace App\Modules\Matching\Domain;

/**
 * A hard salary floor for ONE comparable context (docs/06, section 5): an
 * advertised range is compared only with a floor of the same currency, period,
 * tax basis and contract. A floor without that context is rejected, because
 * B2B net + VAT must never be compared with employment gross by default.
 */
final readonly class SalaryFloor
{
    public const PERIODS = ['hour', 'day', 'month', 'year'];

    public const TAX_BASES = ['gross', 'net', 'net_plus_vat'];

    public function __construct(
        public int $amount,
        public string $currency,
        public string $period,
        public string $taxBasis,
        public string $contract,
    ) {}

    /**
     * The identity of the context the floor applies to.
     */
    public function contextKey(): string
    {
        return implode('|', [$this->currency, $this->period, $this->taxBasis, $this->contract]);
    }

    /**
     * @return array{amount: int, currency: string, period: string, taxBasis: string, contract: string}
     */
    public function toArray(): array
    {
        return [
            'amount' => $this->amount,
            'currency' => $this->currency,
            'period' => $this->period,
            'taxBasis' => $this->taxBasis,
            'contract' => $this->contract,
        ];
    }
}

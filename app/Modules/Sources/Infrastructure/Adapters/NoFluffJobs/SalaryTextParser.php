<?php

namespace App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs;

use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Infrastructure\Parsing\MoneyText;

/**
 * Decimal-safe parser for No Fluff Jobs salary strings (no floats). Handles
 * NBSP/narrow-NBSP thousands separators, en/em dashes, single amounts, open
 * ranges, `M` multipliers, `/ mies.`, `/ godz.`, `/ dzień`, `/ rok`, and hidden
 * salary labels (which always return null rather than 0).
 */
final class SalaryTextParser
{
    private const SOURCE_CODE = 'no_fluff_jobs';

    /**
     * @throws InvalidDomainData
     */
    public function parse(?string $raw): ?ParsedSalaryText
    {
        if ($raw === null) {
            return null;
        }

        $normalized = MoneyText::squash($raw);

        if ($normalized === '' || preg_match('/\d/u', $normalized) !== 1) {
            return null;
        }

        $period = 'unknown';
        $amountAndCurrency = $normalized;

        if (preg_match('/^(.*?)\s*\/\s*(.+)$/u', $normalized, $unitMatch) === 1) {
            $amountAndCurrency = trim($unitMatch[1]);
            $period = MoneyText::periodOfUnit($unitMatch[2]);
        }

        if (preg_match('/^(.*?)\s+([A-Za-z]{2,10})$/u', $amountAndCurrency, $currencyMatch) !== 1) {
            throw new InvalidDomainData('The salary text has no recognizable currency.', self::SOURCE_CODE, 'salary_currency_invalid');
        }

        $rangeText = trim($currencyMatch[1]);
        $currency = $currencyMatch[2];

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidDomainData('The salary currency is not a valid ISO 4217 code.', self::SOURCE_CODE, 'salary_currency_invalid');
        }

        [$minMinor, $maxMinor] = $this->parseRange($rangeText);

        return new ParsedSalaryText($minMinor, $maxMinor, $currency, $period);
    }

    /**
     * @return array{0: ?int, 1: ?int}
     *
     * @throws InvalidDomainData
     */
    private function parseRange(string $rangeText): array
    {
        [$minText, $maxText] = MoneyText::rangeBounds($rangeText);
        $min = $minText === null ? null : $this->parseAmountToMinor($minText);
        $max = $maxText === null ? null : $this->parseAmountToMinor($maxText);

        if ($min !== null && $max !== null && $min > $max) {
            throw new InvalidDomainData('The minimum salary exceeds the maximum salary.', self::SOURCE_CODE, 'salary_range_invalid');
        }

        return [$min, $max];
    }

    /**
     * @throws InvalidDomainData
     */
    private function parseAmountToMinor(string $raw): int
    {
        $compact = MoneyText::compact($raw);

        if ($compact === '') {
            throw new InvalidDomainData('The salary amount is empty.', self::SOURCE_CODE, 'salary_amount_missing');
        }

        if (str_starts_with($compact, '-')) {
            throw new InvalidDomainData('The salary amount cannot be negative.', self::SOURCE_CODE, 'salary_range_invalid');
        }

        return MoneyText::millionsToMinor($compact)
            ?? MoneyText::decimalToMinor($compact)
            ?? throw new InvalidDomainData('The salary amount cannot be parsed as money.', self::SOURCE_CODE, 'salary_range_invalid');
    }
}

<?php

namespace App\Modules\Sources\Infrastructure\Adapters\PracujPl;

use App\Modules\Sources\Application\Data\SalaryOffer;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Infrastructure\Parsing\MoneyText;

/**
 * Decimal-safe parser for Pracuj.pl `salaryDisplayText` strings into minor-unit
 * `SalaryOffer` values. Returns null when text is empty or unparseable, and throws
 * `InvalidDomainData` when a numeric range is inverted.
 */
final class SalaryTextParser
{
    private const SOURCE_CODE = 'pracuj_pl';

    /**
     * @throws InvalidDomainData
     */
    public function parse(?string $raw, ?string $contractLabel = null): ?SalaryOffer
    {
        if ($raw === null) {
            return null;
        }

        $normalized = MoneyText::squash($raw);

        if ($normalized === '' || preg_match('/\d/u', $normalized) !== 1) {
            return null;
        }

        $period = 'unknown';
        $amountSection = $normalized;

        if (preg_match('/^(.*?)\s*\/\s*(.+)$/u', $normalized, $unitMatch) === 1) {
            $amountSection = trim($unitMatch[1]);
            $period = MoneyText::periodOfUnit($unitMatch[2]);
        }

        $taxBasis = MoneyText::taxBasisOf($amountSection);
        $withoutTax = MoneyText::withoutTaxTokens($amountSection);
        $currency = $this->parseCurrency($withoutTax);

        if ($currency === null) {
            return null;
        }

        $rangeText = $this->stripCurrencyTokens($withoutTax);
        $bounds = $this->parseRange($rangeText);

        if ($bounds === null) {
            return null;
        }

        [$minMinor, $maxMinor] = $bounds;

        return new SalaryOffer(
            minMinor: $minMinor,
            maxMinor: $maxMinor,
            currency: $currency,
            period: $period,
            taxBasis: $taxBasis,
            explicit: true,
            contractLabel: $contractLabel,
        );
    }

    private function parseCurrency(string $text): ?string
    {
        if (preg_match('/(?:zł|zl|\bpln\b)/iu', $text) === 1) {
            return 'PLN';
        }

        if (preg_match('/(?:€|\beur\b)/iu', $text) === 1) {
            return 'EUR';
        }

        if (preg_match('/(?:\$|\busd\b)/iu', $text) === 1) {
            return 'USD';
        }

        if (preg_match('/(?:£|\bgbp\b)/iu', $text) === 1) {
            return 'GBP';
        }

        if (preg_match('/\b([A-Z]{3})\b/u', $text, $match) === 1) {
            return $match[1];
        }

        return null;
    }

    private function stripCurrencyTokens(string $text): string
    {
        $stripped = (string) preg_replace('/(?:zł|zl|€|\$|£|\b(?:PLN|EUR|USD|GBP|CHF|CZK)\b)/iu', ' ', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $stripped));
    }

    /**
     * @return array{0: ?int, 1: ?int}|null
     *
     * @throws InvalidDomainData
     */
    private function parseRange(string $rangeText): ?array
    {
        [$minText, $maxText] = MoneyText::rangeBounds($rangeText);
        $min = $minText === null ? null : $this->parseAmountToMinor($minText);
        $max = $maxText === null ? null : $this->parseAmountToMinor($maxText);

        if (($minText !== null && $min === null) || ($maxText !== null && $max === null)) {
            return null;
        }

        if ($min !== null && $max !== null && $min > $max) {
            throw new InvalidDomainData('The Pracuj.pl minimum salary exceeds the maximum salary.', self::SOURCE_CODE, 'salary_range_invalid');
        }

        return [$min, $max];
    }

    private function parseAmountToMinor(string $raw): ?int
    {
        $compact = MoneyText::compact($raw);

        if ($compact === '' || str_starts_with($compact, '-')) {
            return null;
        }

        return MoneyText::decimalToMinor($compact);
    }
}

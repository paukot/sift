<?php

namespace App\Modules\Sources\Infrastructure\Adapters\PracujPl;

use App\Modules\Sources\Application\Data\SalaryOffer;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;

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

        $normalized = trim((string) preg_replace('/[\p{Z}\s]+/u', ' ', $raw));

        if ($normalized === '' || preg_match('/\d/u', $normalized) !== 1) {
            return null;
        }

        $period = 'unknown';
        $amountSection = $normalized;

        if (preg_match('/^(.*?)\s*\/\s*(.+)$/u', $normalized, $unitMatch) === 1) {
            $amountSection = trim($unitMatch[1]);
            $period = $this->parsePeriod($unitMatch[2]);
        }

        $taxBasis = $this->parseTaxBasis($amountSection);
        $withoutTax = $this->stripTaxTokens($amountSection);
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

    private function parsePeriod(string $rawUnit): string
    {
        $unit = mb_strtolower(trim($rawUnit));

        return match (true) {
            str_starts_with($unit, 'mies'),
            str_starts_with($unit, 'mo') => 'month',
            str_starts_with($unit, 'godz'),
            str_starts_with($unit, 'hour'),
            $unit === 'h',
            str_starts_with($unit, 'hr') => 'hour',
            str_starts_with($unit, 'dzie'),
            str_starts_with($unit, 'day') => 'day',
            str_starts_with($unit, 'rok'),
            str_starts_with($unit, 'year'),
            str_starts_with($unit, 'yr') => 'year',
            default => 'unknown',
        };
    }

    private function parseTaxBasis(string $text): string
    {
        if (preg_match('/(?:netto|net)\s*(?:\(\s*\+\s*vat\s*\)|\+\s*vat)|\+\s*vat/iu', $text) === 1) {
            return 'net_plus_vat';
        }

        if (preg_match('/\b(?:netto|net)\b/iu', $text) === 1) {
            return 'net';
        }

        if (preg_match('/\b(?:brutto|gross)\b/iu', $text) === 1) {
            return 'gross';
        }

        return 'unspecified';
    }

    private function stripTaxTokens(string $text): string
    {
        $stripped = (string) preg_replace('/\(\s*\+\s*vat\s*\)/iu', ' ', $text);
        $stripped = (string) preg_replace('/\+\s*vat/iu', ' ', $stripped);
        $stripped = (string) preg_replace('/\b(?:netto|net|brutto|gross)\b/iu', ' ', $stripped);

        return trim((string) preg_replace('/\s+/u', ' ', $stripped));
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
        $stripped = (string) preg_replace('/(?:zł|zl|€|\$|£|\b[A-Za-z]{3}\b)/iu', ' ', $text);
        // Only strip standalone currency remnants; preserve "od", "do", "from", "up to", "to" keywords!
        // Re-run more selectively so "od"/"do"/"from"/"to" are never touched ([A-Za-z]{3} already excludes 2-letter words, but exclude "from" just in case).
        $selective = (string) preg_replace('/(?:zł|zl|€|\$|£|\b(?:PLN|EUR|USD|GBP|CHF|CZK)\b)/iu', ' ', $text);
        unset($stripped);

        return trim((string) preg_replace('/\s+/u', ' ', $selective));
    }

    /**
     * @return array{0: ?int, 1: ?int}|null
     *
     * @throws InvalidDomainData
     */
    private function parseRange(string $rangeText): ?array
    {
        if (preg_match('/^(.+?)\s*[-–—]\s*(.+)$/u', $rangeText, $parts) === 1) {
            $min = $this->parseAmountToMinor($parts[1]);
            $max = $this->parseAmountToMinor($parts[2]);

            if ($min === null || $max === null) {
                return null;
            }

            if ($min > $max) {
                throw new InvalidDomainData('The Pracuj.pl minimum salary exceeds the maximum salary.', self::SOURCE_CODE, 'salary_range_invalid');
            }

            return [$min, $max];
        }

        if (preg_match('/^(?:from|od)\s+(.+)$/iu', $rangeText, $fromMatches) === 1) {
            $min = $this->parseAmountToMinor($fromMatches[1]);

            return $min === null ? null : [$min, null];
        }

        if (preg_match('/^(?:up\s+to|to|do)\s+(.+)$/iu', $rangeText, $toMatches) === 1) {
            $max = $this->parseAmountToMinor($toMatches[1]);

            return $max === null ? null : [null, $max];
        }

        $single = $this->parseAmountToMinor($rangeText);

        return $single === null ? null : [$single, $single];
    }

    private function parseAmountToMinor(string $raw): ?int
    {
        $compact = (string) preg_replace('/[\p{Z}\s]+/u', '', trim($raw));

        if ($compact === '' || str_starts_with($compact, '-')) {
            return null;
        }

        if (preg_match('/^(\d+)(?:[.,](\d{1,2}))?$/', $compact, $matches) !== 1) {
            return null;
        }

        $whole = (int) $matches[1];
        $fraction = isset($matches[2]) ? (int) str_pad($matches[2], 2, '0', STR_PAD_RIGHT) : 0;

        return ($whole * 100) + $fraction;
    }
}

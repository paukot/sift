<?php

namespace App\Modules\Sources\Infrastructure\Parsing;

/**
 * The board-neutral pieces of reading a salary string: whitespace (NBSP and
 * narrow NBSP included), decimal amounts in integer minor units (never
 * floats), range shapes, the period after a slash and the tax-basis tokens.
 * Each board keeps its own wrapper, which decides what an unreadable piece
 * means (skip or `InvalidDomainData`, and with which reason code).
 */
final class MoneyText
{
    /**
     * Collapses every run of Unicode whitespace to one space and trims.
     */
    public static function squash(string $text): string
    {
        return trim((string) preg_replace('/[\p{Z}\s]+/u', ' ', $text));
    }

    /**
     * Removes all whitespace from an amount, so `"12 500,50"` becomes `"12500,50"`.
     */
    public static function compact(string $amount): string
    {
        return (string) preg_replace('/[\p{Z}\s]+/u', '', trim($amount));
    }

    /**
     * A compact decimal amount (`"12500"`, `"12500,5"`, `"12500.50"`) in minor
     * units, or null when it is not one. At most two decimals.
     */
    public static function decimalToMinor(string $compact): ?int
    {
        if (preg_match('/^(\d+)(?:[.,](\d{1,2}))?$/', $compact, $matches) !== 1) {
            return null;
        }

        $whole = (int) $matches[1];
        $fraction = isset($matches[2]) ? (int) str_pad($matches[2], 2, '0', STR_PAD_RIGHT) : 0;

        return ($whole * 100) + $fraction;
    }

    /**
     * A compact amount in millions (`"1.2M"`, `"3m"`) in minor units, or null
     * when it is not one. At most six decimals.
     */
    public static function millionsToMinor(string $compact): ?int
    {
        if (preg_match('/^(\d+)(?:[.,](\d{1,6}))?m$/i', $compact, $matches) !== 1) {
            return null;
        }

        $whole = (int) $matches[1];
        $fraction = str_pad($matches[2] ?? '', 8, '0', STR_PAD_RIGHT);

        return ($whole * 100_000_000) + (int) substr($fraction, 0, 8);
    }

    /**
     * Splits range text into its raw lower and upper amount: `"a - b"` (any
     * dash), `"from a"`/`"od a"`, `"up to b"`/`"to b"`/`"do b"`, or a single
     * amount used for both bounds.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function rangeBounds(string $rangeText): array
    {
        if (preg_match('/^(.+?)\s*[-–—]\s*(.+)$/u', $rangeText, $parts) === 1) {
            return [$parts[1], $parts[2]];
        }

        if (preg_match('/^(?:from|od)\s+(.+)$/iu', $rangeText, $fromMatches) === 1) {
            return [$fromMatches[1], null];
        }

        if (preg_match('/^(?:up\s+to|to|do)\s+(.+)$/iu', $rangeText, $toMatches) === 1) {
            return [null, $toMatches[1]];
        }

        return [$rangeText, $rangeText];
    }

    /**
     * The salary period named by the unit after a slash (`"mies."`, `"godz."`,
     * `"h"`, `"day"`, `"rok"`…), or `unknown`.
     */
    public static function periodOfUnit(string $rawUnit): string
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

    /**
     * The tax basis stated in salary text: `+ VAT` (with or without net) is
     * `net_plus_vat`, net/netto is `net`, gross/brutto is `gross`, anything
     * else `unspecified`.
     */
    public static function taxBasisOf(string $text): string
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

    /**
     * The text with the tax-basis tokens read by `taxBasisOf()` removed.
     */
    public static function withoutTaxTokens(string $text): string
    {
        $stripped = (string) preg_replace('/\(\s*\+\s*vat\s*\)/iu', ' ', $text);
        $stripped = (string) preg_replace('/\+\s*vat/iu', ' ', $stripped);
        $stripped = (string) preg_replace('/\b(?:netto|net|brutto|gross)\b/iu', ' ', $stripped);

        return trim((string) preg_replace('/\s+/u', ' ', $stripped));
    }
}

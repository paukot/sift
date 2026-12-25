<?php

namespace App\Shared\Presentation;

/**
 * Plain-text formatting shared by the pages that show listings. Money stays in
 * integer minor units until the last step and is never converted through a
 * float, and a link that is not http(s) is dropped, so a stored
 * `javascript:` URL can never become a clickable link.
 */
final class DisplayText
{
    /**
     * A salary with the context a reader needs to judge it: the amount or
     * range, currency, period and tax basis.
     */
    public static function salary(?int $minMinor, ?int $maxMinor, string $currency, string $period, string $taxBasis): string
    {
        return self::range($minMinor, $maxMinor)." {$currency} / ".self::period($period).', '.self::taxBasis($taxBasis);
    }

    public static function range(?int $minMinor, ?int $maxMinor): string
    {
        return match (true) {
            $minMinor !== null && $maxMinor !== null && $minMinor === $maxMinor => self::amount($minMinor),
            $minMinor !== null && $maxMinor !== null => self::amount($minMinor).'–'.self::amount($maxMinor),
            $minMinor !== null => 'from '.self::amount($minMinor),
            $maxMinor !== null => 'up to '.self::amount($maxMinor),
            default => 'unpublished',
        };
    }

    public static function period(string $period): string
    {
        return $period === 'unknown' ? 'unknown period' : $period;
    }

    public static function taxBasis(string $taxBasis): string
    {
        return match ($taxBasis) {
            'net_plus_vat' => 'net + VAT',
            'unspecified' => 'tax basis unspecified',
            default => $taxBasis,
        };
    }

    public static function amount(int $minor): string
    {
        $whole = intdiv($minor, 100);
        $cents = abs($minor % 100);
        $formattedWhole = number_format($whole, 0, '.', ' ');

        return $cents === 0 ? $formattedWhole : $formattedWhole.'.'.str_pad((string) $cents, 2, '0', STR_PAD_LEFT);
    }

    /**
     * The URL when it is http or https, otherwise null.
     */
    public static function safeUrl(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);

        return is_string($scheme) && in_array(strtolower($scheme), ['http', 'https'], true) ? $url : null;
    }

    /**
     * A stored city code as a name ("zielona-gora" becomes "Zielona Gora").
     */
    public static function city(string $code): string
    {
        return ucwords(str_replace('-', ' ', $code));
    }

    /**
     * @param  list<array<string, mixed>>  $locations
     * @return list<string>
     */
    public static function locations(array $locations): array
    {
        $formatted = [];

        foreach ($locations as $location) {
            $city = isset($location['city']) && is_string($location['city']) ? trim($location['city']) : '';
            $country = isset($location['country']) && is_string($location['country']) ? trim($location['country']) : '';
            $region = isset($location['region']) && is_string($location['region']) ? trim($location['region']) : '';

            $parts = array_values(array_filter([$city, $region, $country], static fn (string $part): bool => $part !== ''));

            if ($parts !== []) {
                $formatted[] = implode(', ', $parts);
            }
        }

        return array_values(array_unique($formatted));
    }
}

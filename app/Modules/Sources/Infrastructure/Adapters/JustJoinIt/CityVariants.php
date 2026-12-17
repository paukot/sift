<?php

namespace App\Modules\Sources\Infrastructure\Adapters\JustJoinIt;

use App\Modules\Sources\Application\Data\ListingReference;
use DateTimeImmutable;
use Exception;

/**
 * Collapses the per-city copies Just Join IT publishes for one multi-location
 * offer, so only one of them is fetched. The offer page lists every city of
 * the offer (see OfferPageParser), so the other copies add no facts.
 *
 * A slug reads `{company}-{title}-{city}-{category}[-{8 hex}]`. Copies of one
 * offer share every token but the city. That alone is not proof: employers
 * post separate offers with the same title in several cities, and the sitemap
 * cannot tell them apart. A group is therefore collapsed only when the
 * evidence is strong (in 2026-12 sitemaps this kept about 12% of fetches):
 * - at least two in-scope references share the key, the slug minus its city
 *   token, and every city in the group occurs once (a repeated city means
 *   several offers, so the whole group is left alone);
 * - every member has a `lastmod`, all within LASTMOD_WINDOW_SECONDS of each
 *   other: the board writes the copies of one offer together, while separate
 *   offers are usually days apart.
 *
 * The first member in sitemap order is the representative. The others become
 * out of scope with a `variant_of` hint: they are neither fetched nor created,
 * and an already tracked one still gets its discovery sighting, so it is never
 * marked removed while its offer is listed. Multi-word cities ("zielona-gora")
 * leave a different key per city and are simply not collapsed.
 */
final class CityVariants
{
    public const LASTMOD_WINDOW_SECONDS = 900;

    /**
     * @param  list<ListingReference>  $references
     * @return list<ListingReference>
     */
    public static function collapse(array $references): array
    {
        $groups = [];

        foreach ($references as $index => $reference) {
            $parts = $reference->inScope ? self::keyAndCity($reference->externalId) : null;

            if ($parts !== null) {
                $groups[$parts[0]][$index] = $parts[1];
            }
        }

        foreach ($groups as $cities) {
            if (! self::isOneOffer($cities, $references)) {
                continue;
            }

            $indexes = array_keys($cities);
            $representative = $references[$indexes[0]]->externalId;

            foreach (array_slice($indexes, 1) as $index) {
                $variant = $references[$index];
                $references[$index] = new ListingReference(
                    sourceCode: $variant->sourceCode,
                    externalId: $variant->externalId,
                    url: $variant->url,
                    hints: [...$variant->hints, 'variant_of' => $representative],
                    inScope: false,
                );
            }
        }

        return array_values($references);
    }

    /**
     * @return array{string, string}|null the slug without its city, and the city
     */
    private static function keyAndCity(string $slug): ?array
    {
        $tokens = array_values(array_filter(explode('-', strtolower($slug)), static fn (string $token): bool => $token !== ''));

        if ($tokens !== [] && preg_match('/^[0-9a-f]{8}$/', $tokens[array_key_last($tokens)]) === 1) {
            array_pop($tokens);
        }

        if (count($tokens) < 3) {
            return null;
        }

        $city = array_splice($tokens, -2, 1)[0];

        return [implode('-', $tokens), $city];
    }

    /**
     * @param  array<int, string>  $cities  city token per reference index
     * @param  array<int, ListingReference>  $references
     */
    private static function isOneOffer(array $cities, array $references): bool
    {
        if (count($cities) < 2 || count(array_unique($cities)) !== count($cities)) {
            return false;
        }

        $times = [];

        foreach (array_keys($cities) as $index) {
            $lastmod = $references[$index]->hints['lastmod'] ?? null;

            if (! is_string($lastmod) || $lastmod === '') {
                return false;
            }

            try {
                $times[] = (new DateTimeImmutable($lastmod))->getTimestamp();
            } catch (Exception) {
                return false;
            }
        }

        return max($times) - min($times) <= self::LASTMOD_WINDOW_SECONDS;
    }
}

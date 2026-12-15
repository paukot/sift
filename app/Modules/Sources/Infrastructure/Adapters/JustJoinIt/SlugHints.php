<?php

namespace App\Modules\Sources\Infrastructure\Adapters\JustJoinIt;

/**
 * Derives lightweight hints from a Just Join IT job-offer URL slug without
 * making a detail request.
 *
 * Slug shape observed in active-jobs sitemaps:
 * `{company}-{title}-{city}-{category}` optionally followed by `-{8 hex}`.
 * Consecutive hyphens (`--`) collapse safely and trailing 8-hex hashes are
 * stripped when preceded by at least one token.
 */
final class SlugHints
{
    /**
     * @return array{category: ?string, lastmod: ?string}
     */
    public static function extract(string $slug, ?string $lastmod = null): array
    {
        $tokens = array_values(array_filter(
            explode('-', strtolower(trim($slug))),
            static fn (string $token): bool => $token !== '',
        ));

        if ($tokens === []) {
            return ['category' => null, 'lastmod' => $lastmod];
        }

        $last = $tokens[array_key_last($tokens)];

        if (preg_match('/^[0-9a-f]{8}$/', $last) === 1) {
            array_pop($tokens);
        }

        $category = $tokens === [] ? null : $tokens[array_key_last($tokens)];

        return [
            'category' => $category,
            'lastmod' => $lastmod,
        ];
    }
}

<?php

namespace App\Modules\Sources\Infrastructure\Parsing;

/**
 * The discovery cursor of a sitemap adapter: the sitemap part URLs still to
 * read, one per line. Blank lines and surrounding whitespace are ignored.
 */
final class SitemapPartQueue
{
    /**
     * @param  list<string>  $partUrls
     */
    public static function encode(array $partUrls): string
    {
        return implode("\n", $partUrls);
    }

    /**
     * @return list<string>
     */
    public static function decode(string $position): array
    {
        $lines = array_map(trim(...), explode("\n", $position));

        return array_values(array_filter($lines, static fn (string $url): bool => $url !== ''));
    }
}

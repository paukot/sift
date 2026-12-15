<?php

namespace App\Modules\Sources\Infrastructure\Adapters\JustJoinIt;

/**
 * Validated entries of one sitemap index or urlset along with dropped invalid/off-host counts.
 */
final readonly class ParsedSitemap
{
    /**
     * @param  list<SitemapEntry>  $entries
     */
    public function __construct(
        public string $kind,
        public array $entries,
        public int $droppedCount = 0,
    ) {}
}

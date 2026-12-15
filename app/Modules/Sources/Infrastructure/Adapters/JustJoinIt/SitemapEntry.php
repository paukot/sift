<?php

namespace App\Modules\Sources\Infrastructure\Adapters\JustJoinIt;

/**
 * One `<sitemap>` or `<url>` entry parsed from a Just Join IT sitemap XML document.
 */
final readonly class SitemapEntry
{
    public function __construct(
        public string $loc,
        public ?string $lastmod = null,
    ) {}
}

<?php

namespace App\Modules\Sources\Infrastructure\Parsing;

/**
 * One `<sitemap>` or `<url>` entry parsed from a sitemap XML document.
 */
final readonly class SitemapEntry
{
    public function __construct(
        public string $loc,
        public ?string $lastmod = null,
    ) {}
}

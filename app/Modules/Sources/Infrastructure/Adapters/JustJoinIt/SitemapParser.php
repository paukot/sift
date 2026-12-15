<?php

namespace App\Modules\Sources\Infrastructure\Adapters\JustJoinIt;

use App\Modules\Sources\Domain\Failure\ParseChanged;
use XMLReader;

/**
 * Streaming parser for `<sitemapindex>` and `<urlset>` documents with size,
 * entry-count, entity-expansion, and HTTPS allowlisted-host safeguards.
 */
final class SitemapParser
{
    public const KIND_INDEX = 'sitemapindex';

    public const KIND_URLSET = 'urlset';

    public const DEFAULT_MAX_BYTES = 8 * 1024 * 1024;

    public const DEFAULT_MAX_URLS = 50_000;

    /**
     * @param  list<string>  $allowedHosts
     *
     * @throws ParseChanged
     */
    public function parse(
        string $xml,
        array $allowedHosts,
        string $sourceCode,
        int $maxBytes = self::DEFAULT_MAX_BYTES,
        int $maxUrls = self::DEFAULT_MAX_URLS,
    ): ParsedSitemap {
        if (strlen($xml) > $maxBytes) {
            throw new ParseChanged(
                'The sitemap response exceeds the parser size bound.',
                $sourceCode,
                'sitemap_too_large',
                context: ['max_bytes' => $maxBytes],
            );
        }

        if (str_starts_with($xml, "\xEF\xBB\xBF")) {
            $xml = substr($xml, 3);
        }

        $trimmed = trim($xml);

        if ($trimmed === '') {
            throw new ParseChanged('The sitemap document is empty.', $sourceCode, 'sitemap_empty');
        }

        if (preg_match('/<!(?:DOCTYPE|ENTITY)\b/i', $trimmed) === 1) {
            throw new ParseChanged(
                'The sitemap document contains disallowed DTD or entity declarations.',
                $sourceCode,
                'sitemap_unsafe_xml',
            );
        }

        $normalizedHosts = array_map(strtolower(...), $allowedHosts);
        $previousErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $reader = XMLReader::XML($trimmed, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT);

            if (! $reader instanceof XMLReader) {
                throw new ParseChanged('The sitemap XML could not be initialized.', $sourceCode, 'sitemap_invalid_xml');
            }

            try {
                return $this->readDocument($reader, $normalizedHosts, $sourceCode, $maxUrls);
            } finally {
                $reader->close();
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }
    }

    /**
     * @param  list<string>  $allowedHosts
     *
     * @throws ParseChanged
     */
    private function readDocument(XMLReader $reader, array $allowedHosts, string $sourceCode, int $maxUrls): ParsedSitemap
    {
        $kind = null;
        $entries = [];
        $dropped = 0;

        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                continue;
            }

            if ($kind === null) {
                $localName = $reader->localName;

                if ($localName !== self::KIND_INDEX && $localName !== self::KIND_URLSET) {
                    throw new ParseChanged(
                        'The sitemap root element is neither sitemapindex nor urlset.',
                        $sourceCode,
                        'sitemap_unexpected_root',
                        context: ['root' => $localName],
                    );
                }

                $kind = $localName;

                continue;
            }

            $itemTag = $kind === self::KIND_INDEX ? 'sitemap' : 'url';

            if ($reader->depth === 1 && $reader->localName === $itemTag) {
                $entry = $this->readItem($reader, $itemTag);

                if ($entry !== null && $this->isPermittedLoc($entry->loc, $allowedHosts)) {
                    if (count($entries) >= $maxUrls) {
                        throw new ParseChanged(
                            'The sitemap exceeds the maximum entry bound.',
                            $sourceCode,
                            'sitemap_url_limit_exceeded',
                            context: ['max_urls' => $maxUrls],
                        );
                    }

                    $entries[] = $entry;
                } else {
                    $dropped++;
                }
            }
        }

        if (libxml_get_last_error() !== false) {
            throw new ParseChanged('The sitemap XML is malformed.', $sourceCode, 'sitemap_invalid_xml');
        }

        if ($kind === null) {
            throw new ParseChanged('The sitemap has no root element.', $sourceCode, 'sitemap_invalid_xml');
        }

        return new ParsedSitemap($kind, $entries, $dropped);
    }

    private function readItem(XMLReader $reader, string $itemTag): ?SitemapEntry
    {
        if ($reader->isEmptyElement) {
            return null;
        }

        $loc = null;
        $lastmod = null;
        $currentField = null;

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::END_ELEMENT && $reader->depth === 1 && $reader->localName === $itemTag) {
                break;
            }

            if ($reader->nodeType === XMLReader::ELEMENT && $reader->depth === 2) {
                $currentField = in_array($reader->localName, ['loc', 'lastmod'], true) && ! $reader->isEmptyElement
                    ? $reader->localName
                    : null;

                continue;
            }

            if ($reader->nodeType === XMLReader::END_ELEMENT && $reader->depth === 2) {
                $currentField = null;

                continue;
            }

            if ($currentField === null || ($reader->nodeType !== XMLReader::TEXT && $reader->nodeType !== XMLReader::CDATA)) {
                continue;
            }

            if ($currentField === 'loc') {
                $loc = ($loc ?? '').$reader->value;
            } else {
                $lastmod = ($lastmod ?? '').$reader->value;
            }
        }

        $trimmedLoc = $loc === null ? '' : trim($loc);

        if ($trimmedLoc === '') {
            return null;
        }

        $trimmedLastmod = $lastmod === null ? null : trim($lastmod);

        return new SitemapEntry(
            loc: $trimmedLoc,
            lastmod: $trimmedLastmod === '' ? null : $trimmedLastmod,
        );
    }

    /**
     * @param  list<string>  $allowedHosts
     */
    private function isPermittedLoc(string $loc, array $allowedHosts): bool
    {
        $parts = parse_url($loc);

        if (! is_array($parts)) {
            return false;
        }

        if (($parts['scheme'] ?? null) !== 'https' && strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $host = isset($parts['host']) ? strtolower($parts['host']) : '';

        return $host !== '' && in_array($host, $allowedHosts, true);
    }
}

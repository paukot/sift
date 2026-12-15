<?php

namespace App\Modules\Sources\Infrastructure\Adapters\TheProtocol;

/**
 * Extracts offer slugs and GUID identifiers from `theprotocol.it` offer URLs
 * and matches slugs against owner-configured scope keywords.
 */
final class SlugScope
{
    /**
     * @return array{slug: string, guid: string}|null
     */
    public static function extract(string $url): ?array
    {
        $parts = parse_url($url);

        if (! is_array($parts) || isset($parts['query'])) {
            return null;
        }

        $path = $parts['path'] ?? '';

        if (preg_match('%^/szczegoly/praca/([^/?#]+),oferta,([A-Za-z0-9-]+)$%', $path, $matches) !== 1) {
            return null;
        }

        $slug = trim($matches[1]);
        $guid = strtolower(trim($matches[2]));

        if ($slug === '' || $guid === '') {
            return null;
        }

        return [
            'slug' => $slug,
            'guid' => $guid,
        ];
    }

    /**
     * @param  list<string>  $keywords
     */
    public static function matches(string $slug, array $keywords): bool
    {
        if ($keywords === []) {
            return true;
        }

        $normalizedSlug = strtolower(trim($slug));

        if ($normalizedSlug === '') {
            return false;
        }

        foreach ($keywords as $keyword) {
            $clean = strtolower(trim($keyword));

            if ($clean === '') {
                continue;
            }

            if (preg_match('/(?:^|[^a-z0-9])'.preg_quote($clean, '/').'(?:$|[^a-z0-9])/', $normalizedSlug) === 1) {
                return true;
            }
        }

        return false;
    }
}

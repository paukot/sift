<?php

namespace App\Shared\Http;

/**
 * Strips credentials, query strings and fragments from URLs before they are
 * stored in error records, quarantine entries or HTTP metadata.
 */
final class UrlSanitizer
{
    public static function withoutQuery(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        $trimmed = trim($url);

        if ($trimmed === '') {
            return null;
        }

        $parts = parse_url($trimmed);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '/';

        return $scheme.'://'.$host.$port.($path === '' ? '/' : $path);
    }

    public static function stripUrlsQueryStrings(string $message): string
    {
        return (string) preg_replace_callback(
            '#https?://[^\s<>"\']+#i',
            static function (array $matches): string {
                $clean = self::withoutQuery($matches[0]);

                return $clean ?? '[invalid-url]';
            },
            $message,
        );
    }
}

<?php

namespace App\Modules\Sources\Domain;

/**
 * The host and path of a request, in the forms path rules are checked against.
 *
 * Every rule is evaluated against the raw path and against its percent-decoded,
 * dot-segment-free form, so `/jobs/../api/x` or `/%61pi/x` cannot slip past a
 * forbidden rule or an allowlist.
 */
final readonly class RequestTarget
{
    /**
     * @param  list<string>  $candidates  Path plus query in every form to check.
     */
    private function __construct(
        public string $host,
        public array $candidates,
    ) {}

    /**
     * Returns null for anything that is not an absolute http(s) URL with a host.
     */
    public static function fromUrl(string $url): ?self
    {
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        if (! in_array(strtolower($parts['scheme']), ['http', 'https'], true) || $parts['host'] === '') {
            return null;
        }

        $path = $parts['path'] ?? '/';
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';

        return new self(
            strtolower(rtrim($parts['host'], '.')),
            array_values(array_unique([$path.$query, self::normalise($path).$query])),
        );
    }

    private static function normalise(string $path): string
    {
        for ($pass = 0; $pass < 3; $pass++) {
            $decoded = rawurldecode($path);

            if ($decoded === $path) {
                break;
            }

            $path = $decoded;
        }

        $segments = [];
        $parts = explode('/', str_replace('\\', '/', $path));
        $last = $parts[array_key_last($parts)];

        foreach ($parts as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                array_pop($segments);

                continue;
            }

            $segments[] = $segment;
        }

        $normalised = '/'.implode('/', $segments);

        if ($segments !== [] && ($last === '' || $last === '.' || $last === '..')) {
            $normalised .= '/';
        }

        return $normalised;
    }
}

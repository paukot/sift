<?php

namespace App\Modules\Sources\Domain;

use InvalidArgumentException;

/**
 * Wildcard path pattern where `*` matches any run of characters, including
 * slashes. Two flavours exist on purpose:
 *
 * - forbidden(): robots.txt semantics. The pattern is a case-insensitive prefix
 *   of the request path and query; a trailing `$` anchors the end.
 * - allowed(): glob semantics. The whole path and query must match, and the
 *   comparison is case-sensitive, so an allowlist can never be wider than written.
 */
final readonly class PathPattern
{
    private function __construct(private string $regex) {}

    public static function forbidden(string $pattern): self
    {
        $anchoredAtEnd = str_ends_with($pattern, '$');
        $body = $anchoredAtEnd ? substr($pattern, 0, -1) : $pattern;

        return new self('#^'.self::translate($body).($anchoredAtEnd ? '$' : '').'#i');
    }

    public static function allowed(string $pattern): self
    {
        return new self('#^'.self::translate($pattern).'$#');
    }

    public function matches(string $target): bool
    {
        return preg_match($this->regex, $target) === 1;
    }

    private static function translate(string $pattern): string
    {
        if ($pattern === '') {
            throw new InvalidArgumentException('A path pattern cannot be empty.');
        }

        return str_replace('\*', '.*', preg_quote($pattern, '#'));
    }
}

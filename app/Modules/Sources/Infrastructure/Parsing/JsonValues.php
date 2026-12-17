<?php

namespace App\Modules\Sources\Infrastructure\Parsing;

/**
 * Reads scalar text out of decoded board JSON without trusting its types.
 * `text()` is the one cleaning rule: Unicode whitespace runs (including NBSP)
 * collapse to one space and the result is trimmed; blanks become null.
 */
final class JsonValues
{
    public static function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $clean = trim((string) preg_replace('/\s+/u', ' ', $value));

        return $clean === '' ? null : $clean;
    }

    /**
     * The cleaned texts of a JSON array, in order, skipping non-strings and
     * blanks. Anything other than an array gives an empty list.
     *
     * @return list<string>
     */
    public static function stringList(mixed $value, bool $distinct = true): array
    {
        $items = [];

        foreach (is_array($value) ? $value : [] as $item) {
            $text = self::text($item);

            if ($text !== null && (! $distinct || ! in_array($text, $items, true))) {
                $items[] = $text;
            }
        }

        return $items;
    }

    /**
     * The strings of a JSON array that are not blank, exactly as given (not
     * trimmed). Used to read back data a parser has already cleaned.
     *
     * @return list<string>
     */
    public static function nonBlankStrings(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(
            $value,
            static fn (mixed $item): bool => is_string($item) && trim($item) !== '',
        ));
    }

    /**
     * The distinct cleaned texts of one key across a JSON list of objects, in
     * order. When an object lacks `$key` (or holds null there), the fallback
     * keys are tried in turn.
     *
     * @return list<string>
     */
    public static function names(mixed $entries, string $key = 'name', string ...$fallbackKeys): array
    {
        $names = [];

        foreach (is_array($entries) ? $entries : [] as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $raw = null;

            foreach ([$key, ...$fallbackKeys] as $candidateKey) {
                if (isset($entry[$candidateKey])) {
                    $raw = $entry[$candidateKey];

                    break;
                }
            }

            $name = self::text($raw);

            if ($name !== null && ! in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        return $names;
    }
}

<?php

namespace App\Modules\Sources\Infrastructure\Parsing;

/**
 * Builds a plain-text description from the `textSections` list that Pracuj.pl
 * and the:protocol (one publisher, one page model) embed in `__NEXT_DATA__`.
 *
 * Each section is `{sectionType|type, plainText, textElements|elements}`;
 * `plainText` is the section heading followed by its elements, comma-joined.
 * The heading is recovered from that prefix, the elements become paragraphs
 * (prose sections) or "• " items. Technology lists are skipped: they are
 * facets, read separately.
 */
final class TextSectionsDescription
{
    private const SKIPPED_PREFIXES = ['technologies', 'gallery'];

    private const PROSE_TYPES = ['about-project', 'about-us-description', 'about-us'];

    /**
     * @param  mixed  $sections  The raw `textSections` value.
     */
    public static function build(mixed $sections): ?string
    {
        if (! is_array($sections)) {
            return null;
        }

        $blocks = [];

        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }

            $type = $section['sectionType'] ?? $section['type'] ?? '';
            $type = is_string($type) ? $type : '';

            if (self::isSkipped($type)) {
                continue;
            }

            $rawElements = $section['textElements'] ?? $section['elements'] ?? [];
            $elements = self::strings($rawElements);
            $plainText = is_string($section['plainText'] ?? null) ? $section['plainText'] : '';

            if ($elements === [] && trim($plainText) === '') {
                continue;
            }

            if ($elements === []) {
                $blocks[] = ['title' => null, 'paragraphs' => [$plainText]];

                continue;
            }

            $title = self::heading($plainText, is_array($rawElements) ? $rawElements : []);
            $blocks[] = in_array($type, self::PROSE_TYPES, true)
                ? ['title' => $title, 'paragraphs' => $elements]
                : ['title' => $title, 'items' => $elements];
        }

        return DescriptionText::fromSections($blocks);
    }

    private static function isSkipped(string $type): bool
    {
        foreach (self::SKIPPED_PREFIXES as $prefix) {
            if (str_starts_with($type, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<mixed>  $elements  The elements as published, blanks included, so the join matches `plainText`.
     */
    private static function heading(string $plainText, array $elements): ?string
    {
        $joined = implode(', ', array_map(static fn (mixed $element): string => is_string($element) ? $element : '', $elements));

        if ($joined === '' || ! str_ends_with($plainText, $joined)) {
            return null;
        }

        $heading = trim(rtrim(substr($plainText, 0, -strlen($joined)), ', '));

        return $heading === '' ? null : $heading;
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, static fn (mixed $item): bool => is_string($item) && trim($item) !== ''));
    }
}

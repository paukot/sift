<?php

namespace App\Modules\Sources\Infrastructure\Parsing;

use Normalizer;

/**
 * Turns the description markup a board publishes into readable plain text,
 * and computes the digest every adapter uses for a description.
 *
 * fromHtml() keeps the structure a reader needs: headings and paragraphs
 * become their own blocks separated by a blank line, list items become
 * "• " lines, `<br>` becomes a line break. Entities are decoded, invisible
 * characters dropped, spaces collapsed within a line and the text is NFC
 * normalized. Script and style content never survives.
 *
 * hash() digests the text with all whitespace collapsed, so a board that only
 * re-wraps its markup does not look like a changed description.
 */
final class DescriptionText
{
    private const BLOCK_TAGS = 'p|div|section|article|header|footer|h[1-6]|ul|ol|table|tr|blockquote|pre|dl|dt|dd';

    /**
     * Plain text from HTML (or from text that has no markup at all); null when nothing readable remains.
     */
    public static function fromHtml(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        $text = (string) preg_replace('#<(script|style|noscript|template)\b[^>]*>.*?</\1\s*>#is', ' ', $html);
        $text = (string) preg_replace('#<br\s*/?>#i', "\n", $text);
        $text = (string) preg_replace('#<li\b[^>]*>#i', "\n• ", $text);
        $text = (string) preg_replace('#</li\s*>#i', "\n", $text);
        $text = (string) preg_replace('#</?(?:'.self::BLOCK_TAGS.')\b[^>]*>#i', "\n\n", $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return self::tidy($text);
    }

    /**
     * Joins already plain sections into one text: each section is a heading
     * (optional) followed by its paragraphs or "• " items.
     *
     * @param  list<array{title: ?string, paragraphs?: list<string>, items?: list<string>}>  $sections
     */
    public static function fromSections(array $sections): ?string
    {
        $blocks = [];

        foreach ($sections as $section) {
            $lines = [];
            $title = self::tidy((string) ($section['title'] ?? ''));

            foreach ($section['paragraphs'] ?? [] as $paragraph) {
                $clean = self::tidy($paragraph);

                if ($clean !== null) {
                    $lines[] = $clean;
                }
            }

            $items = [];

            foreach ($section['items'] ?? [] as $item) {
                $clean = self::tidy($item);

                if ($clean !== null) {
                    $items[] = '• '.ltrim($clean, '•·-*  ');
                }
            }

            if ($items !== []) {
                $lines[] = implode("\n", $items);
            }

            if ($lines === []) {
                continue;
            }

            $blocks[] = ($title !== null ? $title."\n" : '').implode("\n\n", $lines);
        }

        return $blocks === [] ? null : implode("\n\n", $blocks);
    }

    /**
     * The lowercase sha256 of the text with whitespace collapsed; null for an empty text.
     */
    public static function hash(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $flat = trim((string) preg_replace('/[\p{Z}\s]+/u', ' ', self::normalizeCharacters($text)));

        return $flat === '' ? null : hash('sha256', $flat);
    }

    private static function tidy(string $text): ?string
    {
        $text = self::normalizeCharacters($text);
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $lines = array_map(
            static fn (string $line): string => trim((string) preg_replace('/[^\S\n]+|\p{Z}+/u', ' ', $line)),
            explode("\n", $text),
        );
        $text = trim(implode("\n", $lines));
        $text = (string) preg_replace("/^•[ ]*\n+(?=[^•\n])/mu", '• ', $text);
        $text = (string) preg_replace("/\n{3,}/", "\n\n", $text);
        $text = (string) preg_replace("/(•[^\n]*)\n\n(?=•)/u", "$1\n", $text);

        return $text === '' ? null : $text;
    }

    private static function normalizeCharacters(string $text): string
    {
        if (class_exists(Normalizer::class)) {
            $text = Normalizer::normalize($text, Normalizer::FORM_C) ?: $text;
        }

        return (string) preg_replace('/[\x{00AD}\x{200B}-\x{200D}\x{2060}\x{FEFF}]+/u', '', $text);
    }
}

<?php

namespace App\Modules\Taxonomy\Domain;

use Normalizer;

/**
 * Deterministic text normalization for MATCHING and for `normalized_title`.
 * Display names keep their diacritics; only the matching form is folded.
 *
 * The matching form is: Unicode NFKC when ext-intl is present (it also turns
 * NBSP and narrow NBSP into plain spaces), invisible format characters
 * removed, lowercase, the Polish diacritics mapped to ASCII with an explicit
 * table (no locale or transliterator dependence), every character other than
 * letters, digits, "+", "#" and "." replaced by a space (so "-" and "/" split
 * words and "c#", ".net", "node.js" and "c++" survive), whitespace collapsed,
 * and trailing dots removed from each token ("developer." becomes
 * "developer").
 *
 * Behaviour change bumps the normalizer version (see ListingFacetNormalizer)
 * and the dictionary version, because stored normalized aliases depend on it.
 */
final class TextNormalizer
{
    /**
     * @var array<string, string>
     */
    private const POLISH_DIACRITICS = [
        'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n',
        'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
    ];

    private const PRONOUN = '(?:she|he|they|him|her|them)';

    public function forMatching(string $text): string
    {
        $text = $this->compatibilityNormalize($text);
        $text = mb_strtolower($text, 'UTF-8');
        $text = strtr($text, self::POLISH_DIACRITICS);
        $text = (string) preg_replace('/[^\p{L}\p{N}+#.]+/u', ' ', $text);

        $tokens = [];

        foreach (explode(' ', trim($text)) as $token) {
            $token = rtrim($token, '.');

            if ($token === '' || preg_match('/^[+#.]+$/', $token) === 1) {
                continue;
            }

            $tokens[] = $token;
        }

        return implode(' ', $tokens);
    }

    /**
     * @return list<string>
     */
    public function tokens(string $text): array
    {
        $normalized = $this->forMatching($text);

        return $normalized === '' ? [] : explode(' ', $normalized);
    }

    /**
     * The title in matching form with gender and format noise removed:
     * "(m/f/d)", "(k/m)", "(f/m/x)", "(She/He/They)", "(all genders)" and a
     * trailing "m/f/d", plus separators left dangling at either end.
     */
    public function forTitle(string $title): string
    {
        return $this->forMatching($this->stripTitleNoise($title));
    }

    public function stripTitleNoise(string $title): string
    {
        $title = $this->compatibilityNormalize($title);
        $title = (string) preg_replace('/\s+/u', ' ', $title);

        $genderLetters = '[mfwdkxgzż]';
        $pronoun = self::PRONOUN;
        $brackets = [
            "/[(\\[]\\s*(?:{$genderLetters}\\s*[\\/|]\\s*){1,3}{$genderLetters}\\s*[)\\]]/iu",
            "/[(\\[]\\s*{$pronoun}(?:\\s*[\\/,|]\\s*{$pronoun}){1,2}\\s*[)\\]]/iu",
            '/[(\[]\s*(?:all\s+genders?|gender[\s-]*neutral|wszystkie\s+p[łl]cie|gn)\s*[)\]]/iu',
        ];

        foreach ($brackets as $pattern) {
            $title = (string) preg_replace($pattern, ' ', $title);
        }

        $title = (string) preg_replace("/\\s+(?:{$genderLetters}\\s*\\/\\s*){1,3}{$genderLetters}\\s*\$/iu", ' ', $title);
        $title = (string) preg_replace('/^[\s\-–—|,;:\/·•]+|[\s\-–—|,;:\/·•]+$/u', '', $title);

        return trim((string) preg_replace('/\s+/u', ' ', $title));
    }

    private function compatibilityNormalize(string $text): string
    {
        if (class_exists(Normalizer::class)) {
            $normalized = Normalizer::normalize($text, Normalizer::FORM_KC);

            if ($normalized !== false) {
                $text = $normalized;
            }
        }

        // Soft hyphen, zero-width space and joiners, BOM and similar format characters.
        $text = (string) preg_replace('/\p{Cf}+/u', '', $text);

        return (string) preg_replace('/\p{Z}+/u', ' ', $text);
    }
}

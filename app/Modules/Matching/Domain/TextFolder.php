<?php

namespace App\Modules\Matching\Domain;

use Normalizer;

/**
 * Case- and diacritic-insensitive phrase matching on word boundaries (docs/06,
 * section 3). "go" never matches inside "Django", and a phrase such as "C++" or
 * "node.js" is matched as written. Folding is locale independent: Unicode
 * decomposition, removal of combining marks, lower-casing and the one Polish
 * letter that does not decompose.
 */
final class TextFolder
{
    public static function fold(string $text): string
    {
        $decomposed = class_exists(Normalizer::class) ? Normalizer::normalize($text, Normalizer::FORM_D) : $text;
        $stripped = preg_replace('/\p{Mn}+/u', '', $decomposed === false ? $text : $decomposed) ?? $text;

        return strtr(mb_strtolower($stripped, 'UTF-8'), ['ł' => 'l']);
    }

    /**
     * Whether the folded phrase occurs in the folded text as a whole word or
     * word sequence.
     */
    public static function containsPhrase(string $text, string $phrase): bool
    {
        $needle = self::fold(trim($phrase));

        if ($needle === '') {
            return false;
        }

        return preg_match('/(?<![\p{L}\p{N}])'.preg_quote($needle, '/').'(?![\p{L}\p{N}])/u', self::fold($text)) === 1;
    }

    /**
     * Whether two names are equal after folding and collapsing whitespace.
     */
    public static function sameName(string $left, string $right): bool
    {
        return self::collapse($left) === self::collapse($right);
    }

    private static function collapse(string $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', self::fold($name)) ?? '');
    }
}

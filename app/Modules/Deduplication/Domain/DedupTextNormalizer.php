<?php

namespace App\Modules\Deduplication\Domain;

use Normalizer;

/**
 * Pure, locale-independent text normalization for deduplication blocking and
 * similarity scoring: NFKC folding, lowercase, Polish diacritics mapped to
 * ASCII, non-alphanumeric punctuation folded to single spaces.
 */
final class DedupTextNormalizer
{
    /**
     * @var array<string, string>
     */
    private const POLISH_DIACRITICS = [
        'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n',
        'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
    ];

    public function normalize(string $text): string
    {
        if (class_exists(Normalizer::class)) {
            $nfkc = Normalizer::normalize($text, Normalizer::FORM_KC);

            if ($nfkc !== false) {
                $text = $nfkc;
            }
        }

        $text = (string) preg_replace('/\p{Cf}+/u', '', $text);
        $text = (string) preg_replace('/\p{Z}+/u', ' ', $text);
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
        $normalized = $this->normalize($text);

        return $normalized === '' ? [] : explode(' ', $normalized);
    }

    public function normalizeDomain(?string $domain): string
    {
        if ($domain === null) {
            return '';
        }

        $trimmed = strtolower(trim($domain));

        if (str_starts_with($trimmed, 'www.')) {
            $trimmed = substr($trimmed, 4);
        }

        return $trimmed;
    }
}

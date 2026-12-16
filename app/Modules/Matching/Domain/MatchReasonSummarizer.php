<?php

namespace App\Modules\Matching\Domain;

/**
 * Formats deterministic match reasons into brief human-readable labels for notifications.
 */
final class MatchReasonSummarizer
{
    /**
     * @param  list<Reason>  $reasons
     * @return list<string>
     */
    public static function summarizeDomainReasons(array $reasons, int $limit = 4): array
    {
        $raw = [];

        foreach ($reasons as $reason) {
            if ($reason->severity !== ReasonSeverity::Match) {
                continue;
            }

            $raw[] = [
                'code' => $reason->code->value,
                'evidence' => $reason->evidence,
            ];
        }

        return self::summarizeRawReasons($raw, $limit);
    }

    /**
     * @param  list<array<string, mixed>>  $reasons
     * @return list<string>
     */
    public static function summarizeRawReasons(array $reasons, int $limit = 4): array
    {
        $labels = [];

        foreach ($reasons as $entry) {
            if (count($labels) >= $limit) {
                break;
            }

            $severity = $entry['severity'] ?? null;
            if (is_string($severity) && $severity !== ReasonSeverity::Match->value) {
                continue;
            }

            $code = $entry['code'] ?? null;
            if (! is_string($code) || $code === '') {
                continue;
            }

            $text = str_replace('_', ' ', ucfirst($code));
            $evidence = $entry['evidence'] ?? [];
            $detail = is_array($evidence) ? self::extractDetail($evidence) : null;

            $labels[] = $detail !== null ? sprintf('%s (%s)', $text, $detail) : $text;
        }

        return array_values(array_unique($labels));
    }

    /**
     * @param  array<array-key, mixed>  $evidence
     */
    private static function extractDetail(array $evidence): ?string
    {
        foreach (['skill', 'role', 'seniority', 'workMode', 'contract'] as $key) {
            $value = $evidence[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return $value;
            }
        }

        foreach (['phrases', 'covered'] as $listKey) {
            $list = $evidence[$listKey] ?? null;
            if (is_array($list)) {
                $strings = array_values(array_filter($list, is_string(...)));
                if ($strings !== []) {
                    return implode(', ', array_slice($strings, 0, 3));
                }
            }
        }

        return null;
    }
}

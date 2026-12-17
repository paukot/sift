<?php

namespace App\Modules\Notifications\Domain;

/**
 * Escapes untrusted listing text for Discord Markdown and neutralizes mass/user mentions (docs/07, section 8).
 */
final class DiscordMarkdown
{
    /**
     * Escape Discord formatting characters and prevent @everyone/@here/entity mentions from untrusted text.
     */
    public static function escape(string $text): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($text));
        $singleLine = $collapsed === null ? trim($text) : $collapsed;

        if ($singleLine === '') {
            return '';
        }

        // Neutralize mentions before escaping symbols so no combination triggers pings.
        $demetioned = preg_replace('/@(everyone|here)/i', "@\u{200B}$1", $singleLine) ?? $singleLine;
        $demetioned = str_replace(['<@', '<#', '<&'], ["<\u{200B}@", "<\u{200B}#", "<\u{200B}&"], $demetioned);

        return preg_replace('/([\\\\*_~`|>\[\]])/', '\\\\$1', $demetioned) ?? $demetioned;
    }

    /**
     * Collapse whitespace for places that never render Markdown (embed author and footer).
     */
    public static function plain(string $text): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($text)) ?? trim($text);

        return preg_replace('/@(everyone|here)/i', "@\u{200B}$1", $collapsed) ?? $collapsed;
    }

    /**
     * Truncate a plain string cleanly on character boundaries.
     */
    public static function truncate(string $text, int $maxLength): string
    {
        if ($maxLength <= 0) {
            return '';
        }

        if (mb_strlen($text) <= $maxLength) {
            return $text;
        }

        if ($maxLength === 1) {
            return '…';
        }

        return rtrim(mb_substr($text, 0, $maxLength - 1)).'…';
    }
}

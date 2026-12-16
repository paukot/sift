<?php

namespace App\Modules\Notifications\Infrastructure\Discord;

/**
 * Validates Discord channel webhook URLs strictly so arbitrary/private hosts cannot be dialed (docs/12, section 9).
 */
final class DiscordWebhookUrl
{
    /** @var list<string> */
    private const ALLOWED_HOSTS = [
        'discord.com',
        'discordapp.com',
        'ptb.discord.com',
        'canary.discord.com',
    ];

    public static function isValid(string $url): bool
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');

        if ($scheme !== 'https' || ! in_array($host, self::ALLOWED_HOSTS, true)) {
            return false;
        }

        if (isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['port'])) {
            return false;
        }

        return preg_match('#^/api/webhooks/[0-9]{10,30}/[A-Za-z0-9_.\-]{10,}$#', $path) === 1;
    }

    public static function withWaitQuery(string $url): string
    {
        return rtrim(trim($url), '/').'?wait=true';
    }
}

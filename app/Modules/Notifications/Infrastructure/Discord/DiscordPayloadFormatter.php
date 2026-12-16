<?php

namespace App\Modules\Notifications\Infrastructure\Discord;

use App\Modules\Notifications\Application\Data\NotificationMessage;

/**
 * Serializes a NotificationMessage into a Discord message request body with mentions disabled.
 */
final class DiscordPayloadFormatter
{
    public const DISCORD_CONTENT_LIMIT = 2000;

    /**
     * @return array{content: string, allowed_mentions: array{parse: list<string>}}
     */
    public function format(NotificationMessage $message): array
    {
        $parts = [$message->title];

        if ($message->lines !== []) {
            $parts[] = implode("\n", $message->lines);
        }

        if ($message->url !== null) {
            $alreadyIncluded = str_contains($parts[count($parts) - 1] ?? '', $message->url);
            if (! $alreadyIncluded) {
                $parts[] = $message->url;
            }
        }

        $content = implode("\n", $parts);
        if (mb_strlen($content) > self::DISCORD_CONTENT_LIMIT) {
            $content = rtrim(mb_substr($content, 0, self::DISCORD_CONTENT_LIMIT - 1)).'…';
        }

        return [
            'content' => $content,
            'allowed_mentions' => [
                'parse' => [],
            ],
        ];
    }
}

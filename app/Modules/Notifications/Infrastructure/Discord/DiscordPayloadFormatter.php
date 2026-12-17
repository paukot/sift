<?php

namespace App\Modules\Notifications\Infrastructure\Discord;

use App\Modules\Notifications\Application\Data\NotificationMessage;
use App\Modules\Notifications\Domain\RenderedDiscordEmbed;

/**
 * Serializes a NotificationMessage into a Discord message request body with mentions disabled.
 * A message that carries an embed is sent as that embed alone; any other is sent as plain text.
 */
final class DiscordPayloadFormatter
{
    public const DISCORD_CONTENT_LIMIT = 2000;

    /**
     * @return array{content?: string, embeds?: list<array<string, mixed>>, allowed_mentions: array{parse: list<string>}}
     */
    public function format(NotificationMessage $message): array
    {
        if ($message->embed !== null) {
            return [
                'embeds' => [$this->embed($message->embed)],
                'allowed_mentions' => [
                    'parse' => [],
                ],
            ];
        }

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

    /**
     * @return array<string, mixed>
     */
    private function embed(RenderedDiscordEmbed $embed): array
    {
        $body = [
            'title' => $embed->title,
            'color' => $embed->color,
            'fields' => $embed->fields,
        ];

        if ($embed->url !== null) {
            $body['url'] = $embed->url;
        }

        if ($embed->description !== '') {
            $body['description'] = $embed->description;
        }

        if ($embed->authorName !== null && $embed->authorName !== '') {
            $body['author'] = ['name' => $embed->authorName];
        }

        if ($embed->footer !== null && $embed->footer !== '') {
            $body['footer'] = ['text' => $embed->footer];
        }

        if ($embed->timestamp !== null) {
            $body['timestamp'] = $embed->timestamp;
        }

        return $body;
    }
}

<?php

namespace App\Modules\Notifications\Domain;

/**
 * Structured Discord embed for a rendered notification. Every text field is already
 * escaped and bounded below Discord's embed limits, so a transport only serializes it.
 */
final readonly class RenderedDiscordEmbed
{
    /**
     * @param  list<array{name: string, value: string, inline: bool}>  $fields
     */
    public function __construct(
        public string $title,
        public ?string $url,
        public string $description,
        public int $color,
        public ?string $authorName,
        public array $fields,
        public ?string $footer,
        public ?string $timestamp,
    ) {}
}

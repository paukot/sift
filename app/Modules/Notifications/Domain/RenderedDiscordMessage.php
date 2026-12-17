<?php

namespace App\Modules\Notifications\Domain;

/**
 * Domain value representing a formatted, size-bounded Discord notification ready for gateway mapping.
 */
final readonly class RenderedDiscordMessage
{
    /**
     * @param  list<string>  $lines
     */
    public function __construct(
        public string $idempotencyKey,
        public string $title,
        public array $lines,
        public ?string $url = null,
        public ?RenderedDiscordEmbed $embed = null,
    ) {}

    /**
     * Render into plain Discord message content bounded below Discord's 2000-character limit.
     */
    public function toContentString(): string
    {
        if ($this->lines === []) {
            return $this->title;
        }

        return $this->title."\n".implode("\n", $this->lines);
    }
}

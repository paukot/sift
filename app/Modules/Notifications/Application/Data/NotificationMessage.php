<?php

namespace App\Modules\Notifications\Application\Data;

use App\Modules\Notifications\Domain\RenderedDiscordEmbed;
use InvalidArgumentException;

/**
 * A short, deterministic message (docs/07, section 8). The idempotency key
 * identifies the event, so a retry never creates a second message.
 */
final readonly class NotificationMessage
{
    public const MAX_TITLE_LENGTH = 256;

    public const MAX_LINES = 20;

    public const MAX_LINE_LENGTH = 1000;

    /**
     * @param  list<string>  $lines
     */
    public function __construct(
        public string $idempotencyKey,
        public string $title,
        public array $lines = [],
        public ?string $url = null,
        public ?RenderedDiscordEmbed $embed = null,
    ) {
        if (preg_match('/^[A-Za-z0-9:_\-.]{1,255}$/', $idempotencyKey) !== 1) {
            throw new InvalidArgumentException('An idempotency key is 1 to 255 letters, digits or : _ - . characters.');
        }

        if (trim($title) === '' || mb_strlen($title) > self::MAX_TITLE_LENGTH) {
            throw new InvalidArgumentException('A notification title is 1 to '.self::MAX_TITLE_LENGTH.' characters.');
        }

        if (count($lines) > self::MAX_LINES) {
            throw new InvalidArgumentException('A notification has at most '.self::MAX_LINES.' lines.');
        }

        foreach ($lines as $line) {
            if (mb_strlen($line) > self::MAX_LINE_LENGTH) {
                throw new InvalidArgumentException('A notification line has at most '.self::MAX_LINE_LENGTH.' characters.');
            }
        }

        if ($url !== null && preg_match('#^https://[^\s]+$#', $url) !== 1) {
            throw new InvalidArgumentException('A notification link must be an https URL.');
        }
    }
}

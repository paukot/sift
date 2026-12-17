<?php

namespace App\Modules\Notifications\Domain;

/**
 * Discord authorization URLs derived from the configured Bot Application ID so users
 * can add the bot to their Discord apps or a shared server in one click.
 */
final readonly class DiscordBotInvite
{
    private const APPLICATION_ID_PATTERN = '/^[0-9]{17,22}$/';

    private function __construct(
        public string $applicationId,
        public string $installUrl,
        public string $serverUrl,
    ) {}

    public static function fromApplicationId(?string $applicationId): ?self
    {
        if (! is_string($applicationId)) {
            return null;
        }

        $clean = trim($applicationId);
        if (preg_match(self::APPLICATION_ID_PATTERN, $clean) !== 1) {
            return null;
        }

        return new self(
            applicationId: $clean,
            installUrl: 'https://discord.com/oauth2/authorize?client_id='.$clean,
            serverUrl: 'https://discord.com/oauth2/authorize?client_id='.$clean.'&permissions=0&scope=bot',
        );
    }
}

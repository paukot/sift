<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Domain\ChannelConfigurationInvalid;
use App\Modules\Notifications\Domain\ChannelType;

/**
 * Validates that an explicit fallback channel exists, belongs to the owner, and is a verified webhook channel.
 */
final readonly class ChannelFallbackValidator
{
    public function __construct(private NotificationChannelRepository $channels) {}

    public function validate(string $userId, ?string $selfChannelId, ?string $fallbackChannelId): void
    {
        if ($fallbackChannelId === null) {
            return;
        }

        if ($selfChannelId !== null && $fallbackChannelId === $selfChannelId) {
            throw ChannelConfigurationInvalid::because('A channel cannot use itself as a fallback.');
        }

        $fallback = $this->channels->findForUser($userId, $fallbackChannelId);
        if ($fallback === null) {
            throw ChannelConfigurationInvalid::because('Fallback channel was not found.');
        }

        if ($fallback->type !== ChannelType::DiscordWebhook) {
            throw ChannelConfigurationInvalid::because('Fallback channel must be a Discord webhook channel.');
        }

        if (! $fallback->enabled || ! $fallback->isVerified()) {
            throw ChannelConfigurationInvalid::because('Fallback channel must be enabled and verified.');
        }
    }
}

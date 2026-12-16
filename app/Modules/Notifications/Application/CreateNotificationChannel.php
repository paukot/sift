<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Data\ChannelCreationResult;
use App\Modules\Notifications\Application\Data\NewNotificationChannel;
use App\Modules\Notifications\Domain\ChannelType;
use App\Modules\Notifications\Domain\DiscordWebhookUrl;
use App\Shared\Clock\Clock;
use Illuminate\Support\Str;

/**
 * Registers a Discord Webhook or Discord DM channel for the owner.
 */
final readonly class CreateNotificationChannel
{
    public function __construct(
        private NotificationChannelRepository $channels,
        private ChannelFallbackValidator $fallbackValidator,
        private DiscordVerificationDispatcher $verificationDispatcher,
        private Clock $clock,
    ) {}

    public function __invoke(
        string $userId,
        ChannelType|string $type,
        string $name,
        ?string $discordUserId = null,
        ?string $webhookUrl = null,
        ?string $fallbackChannelId = null,
        bool $enabled = true,
    ): ChannelCreationResult {
        $resolvedType = is_string($type) ? ChannelType::from($type) : $type;
        $trimmedName = trim($name);
        if ($trimmedName === '' || mb_strlen($trimmedName) > 120) {
            throw ChannelConfigurationInvalid::because('Channel name must be 1 to 120 characters.');
        }

        $this->fallbackValidator->validate($userId, null, $fallbackChannelId);

        if ($resolvedType === ChannelType::DiscordWebhook) {
            $cleanUrl = $webhookUrl !== null ? trim($webhookUrl) : '';
            if (! DiscordWebhookUrl::isValid($cleanUrl)) {
                throw ChannelConfigurationInvalid::because('Webhook URL must be a valid https://discord.com/api/webhooks/{id}/{token} URL.');
            }

            if ($fallbackChannelId !== null) {
                throw ChannelConfigurationInvalid::because('Only Discord DM channels may configure a webhook fallback.');
            }

            $channel = $this->channels->create(new NewNotificationChannel(
                id: (string) Str::uuid7(),
                userId: $userId,
                type: ChannelType::DiscordWebhook,
                name: $trimmedName,
                plainSecret: $cleanUrl,
                verifiedAt: $this->clock->now()->toDateTimeImmutable(),
                enabled: $enabled,
            ));

            return new ChannelCreationResult($channel, verificationDelivered: true);
        }

        $cleanDiscordUserId = $discordUserId !== null ? trim($discordUserId) : '';
        if (preg_match('/^[0-9]{17,22}$/', $cleanDiscordUserId) !== 1) {
            throw ChannelConfigurationInvalid::because('Discord user ID must be a 17-to-22-digit numeric snowflake ID.');
        }

        $channel = $this->channels->create(new NewNotificationChannel(
            id: (string) Str::uuid7(),
            userId: $userId,
            type: ChannelType::DiscordDm,
            name: $trimmedName,
            discordUserId: $cleanDiscordUserId,
            enabled: $enabled,
            fallbackChannelId: $fallbackChannelId,
        ));

        return $this->verificationDispatcher->issueAndSend($channel);
    }
}

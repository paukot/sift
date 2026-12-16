<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Data\NotificationChannelRecord;
use App\Modules\Notifications\Domain\ChannelConfigurationInvalid;
use App\Modules\Notifications\Domain\ChannelNotFound;
use App\Modules\Notifications\Domain\ChannelType;
use App\Modules\Notifications\Domain\DiscordWebhookUrl;

/**
 * Updates channel label, enabled flag, webhook secret, or explicit DM-to-webhook fallback.
 */
final readonly class UpdateNotificationChannel
{
    public function __construct(
        private NotificationChannelRepository $channels,
        private ChannelFallbackValidator $fallbackValidator,
    ) {}

    public function __invoke(
        string $userId,
        string $channelId,
        string $name,
        bool $enabled,
        ?string $fallbackChannelId,
        ?string $webhookUrl = null,
    ): NotificationChannelRecord {
        $channel = $this->channels->findForUser($userId, $channelId);
        if ($channel === null) {
            throw ChannelNotFound::withId($channelId);
        }

        $trimmedName = trim($name);
        if ($trimmedName === '' || mb_strlen($trimmedName) > 120) {
            throw ChannelConfigurationInvalid::because('Channel name must be 1 to 120 characters.');
        }

        if ($channel->type === ChannelType::DiscordWebhook && $fallbackChannelId !== null) {
            throw ChannelConfigurationInvalid::because('Only Discord DM channels may configure a webhook fallback.');
        }

        $this->fallbackValidator->validate($userId, $channel->id, $fallbackChannelId);

        $replaceSecret = false;
        $newSecret = null;

        if ($channel->type === ChannelType::DiscordWebhook && $webhookUrl !== null && trim($webhookUrl) !== '') {
            $cleanUrl = trim($webhookUrl);
            if (! DiscordWebhookUrl::isValid($cleanUrl)) {
                throw ChannelConfigurationInvalid::because('Webhook URL must be a valid https://discord.com/api/webhooks/{id}/{token} URL.');
            }
            $replaceSecret = true;
            $newSecret = $cleanUrl;
        }

        return $this->channels->updateSettings(
            channelId: $channel->id,
            name: $trimmedName,
            enabled: $enabled,
            fallbackChannelId: $fallbackChannelId,
            plainSecret: $newSecret,
            replaceSecret: $replaceSecret,
        );
    }
}

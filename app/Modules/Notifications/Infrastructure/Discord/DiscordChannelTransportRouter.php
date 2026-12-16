<?php

namespace App\Modules\Notifications\Infrastructure\Discord;

use App\Modules\Notifications\Application\Contracts\ChannelDeliveryTransport;
use App\Modules\Notifications\Application\Data\DeliveryResult;
use App\Modules\Notifications\Application\Data\NotificationChannelRecord;
use App\Modules\Notifications\Application\Data\NotificationMessage;
use App\Modules\Notifications\Domain\ChannelType;

/**
 * Routes channel deliveries to either the Discord Bot DM or Webhook transport.
 */
final readonly class DiscordChannelTransportRouter implements ChannelDeliveryTransport
{
    public function __construct(
        private DiscordBotDmTransport $dmTransport,
        private DiscordWebhookTransport $webhookTransport,
    ) {}

    public function deliver(NotificationChannelRecord $channel, NotificationMessage $message): DeliveryResult
    {
        return match ($channel->type) {
            ChannelType::DiscordDm => $this->dmTransport->deliver($channel, $message),
            ChannelType::DiscordWebhook => $this->webhookTransport->deliver($channel, $message),
        };
    }
}

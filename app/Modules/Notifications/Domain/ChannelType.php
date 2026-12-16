<?php

namespace App\Modules\Notifications\Domain;

/**
 * Supported delivery channel transports (docs/07, section 6).
 */
enum ChannelType: string
{
    case DiscordDm = 'discord_dm';
    case DiscordWebhook = 'discord_webhook';
}

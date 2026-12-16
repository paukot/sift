<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Data\ChannelCreationResult;
use App\Modules\Notifications\Domain\ChannelConfigurationInvalid;
use App\Modules\Notifications\Domain\ChannelNotFound;
use App\Modules\Notifications\Domain\ChannelType;

/**
 * Re-issues and dispatches a fresh verification code to an unverified Discord DM channel.
 */
final readonly class ResendDiscordVerification
{
    public function __construct(
        private NotificationChannelRepository $channels,
        private DiscordVerificationDispatcher $verificationDispatcher,
    ) {}

    public function __invoke(string $userId, string $channelId): ChannelCreationResult
    {
        $channel = $this->channels->findForUser($userId, $channelId);
        if ($channel === null) {
            throw ChannelNotFound::withId($channelId);
        }

        if ($channel->type !== ChannelType::DiscordDm) {
            throw ChannelConfigurationInvalid::because('Only Discord DM channels support verification resends.');
        }

        return $this->verificationDispatcher->issueAndSend($channel);
    }
}

<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Data\NotificationChannelRecord;
use App\Modules\Notifications\Domain\ChannelConfigurationInvalid;
use App\Modules\Notifications\Domain\ChannelNotFound;
use App\Modules\Notifications\Domain\ChannelType;
use App\Shared\Clock\Clock;

/**
 * Verifies ownership of a Discord DM channel with the 6-character code sent via DM.
 */
final readonly class VerifyDiscordChannel
{
    public function __construct(
        private NotificationChannelRepository $channels,
        private Clock $clock,
    ) {}

    public function __invoke(string $userId, string $channelId, string $code): NotificationChannelRecord
    {
        $channel = $this->channels->findForUser($userId, $channelId);
        if ($channel === null) {
            throw ChannelNotFound::withId($channelId);
        }

        if ($channel->type !== ChannelType::DiscordDm) {
            throw ChannelConfigurationInvalid::because('Only Discord DM channels require verification.');
        }

        if ($channel->isVerified()) {
            return $channel;
        }

        $storedHash = $this->channels->verificationTokenHash($channel->id);
        $now = $this->clock->now()->toDateTimeImmutable();

        if ($storedHash === null || $channel->verificationExpiresAt === null) {
            throw ChannelConfigurationInvalid::because('No active verification challenge exists. Request a new code.');
        }

        if ($now > $channel->verificationExpiresAt) {
            throw ChannelConfigurationInvalid::because('Verification code has expired. Request a new code.');
        }

        $normalizedCode = strtoupper(trim($code));
        if ($normalizedCode === '' || ! hash_equals($storedHash, hash('sha256', $normalizedCode))) {
            throw ChannelConfigurationInvalid::because('Verification code does not match.');
        }

        return $this->channels->markVerified($channel->id, $now);
    }
}

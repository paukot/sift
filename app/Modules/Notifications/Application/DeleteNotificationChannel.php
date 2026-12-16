<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Domain\ChannelNotFound;

/**
 * Removes an owner's notification channel.
 */
final readonly class DeleteNotificationChannel
{
    public function __construct(private NotificationChannelRepository $channels) {}

    public function __invoke(string $userId, string $channelId): void
    {
        if (! $this->channels->deleteForUser($userId, $channelId)) {
            throw ChannelNotFound::withId($channelId);
        }
    }
}

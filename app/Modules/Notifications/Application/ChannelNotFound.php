<?php

namespace App\Modules\Notifications\Application;

use RuntimeException;

/**
 * Raised when a requested notification channel does not exist for the owner.
 */
final class ChannelNotFound extends RuntimeException
{
    public static function withId(string $channelId): self
    {
        return new self(sprintf('Notification channel [%s] was not found.', $channelId));
    }
}

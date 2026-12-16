<?php

namespace App\Modules\Notifications\Application\Data;

/**
 * Result of registering a notification channel and (for Discord DM) attempting verification delivery.
 */
final readonly class ChannelCreationResult
{
    public function __construct(
        public NotificationChannelRecord $channel,
        public bool $verificationDelivered,
        public ?string $verificationError = null,
    ) {}
}

<?php

namespace App\Modules\Notifications\Application\Data;

use App\Modules\Notifications\Domain\ChannelType;
use DateTimeImmutable;

/**
 * Input payload for persisting a new notification channel.
 */
final readonly class NewNotificationChannel
{
    /**
     * @param  array<string, mixed>  $configuration
     */
    public function __construct(
        public string $id,
        public string $userId,
        public ChannelType $type,
        public string $name,
        public ?string $discordUserId = null,
        public ?string $discordDmChannelId = null,
        public ?string $plainSecret = null,
        public ?string $verificationTokenHash = null,
        public ?DateTimeImmutable $verificationExpiresAt = null,
        public ?DateTimeImmutable $verifiedAt = null,
        public bool $enabled = true,
        public ?string $fallbackChannelId = null,
        public array $configuration = [],
    ) {}
}

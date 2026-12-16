<?php

namespace App\Modules\Notifications\Application\Data;

use App\Modules\Notifications\Domain\ChannelType;
use App\Modules\Notifications\Domain\DeliveryErrorCode;
use DateTimeImmutable;

/**
 * Sanitized read projection of a notification channel. Encrypted secrets never leave the repository here.
 */
final readonly class NotificationChannelRecord
{
    /**
     * @param  array<string, mixed>  $configuration
     */
    public function __construct(
        public string $id,
        public string $userId,
        public ChannelType $type,
        public string $name,
        public ?string $discordUserId,
        public ?string $discordDmChannelId,
        public bool $hasSecret,
        public bool $hasPendingVerification,
        public ?DateTimeImmutable $verificationExpiresAt,
        public ?DateTimeImmutable $verifiedAt,
        public bool $enabled,
        public ?string $fallbackChannelId,
        public ?DeliveryErrorCode $lastErrorCode,
        public ?string $lastErrorMessage,
        public ?DateTimeImmutable $lastFailedAt,
        public array $configuration,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    public function isVerified(): bool
    {
        return $this->verifiedAt !== null;
    }
}

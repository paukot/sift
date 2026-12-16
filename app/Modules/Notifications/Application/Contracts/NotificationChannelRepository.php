<?php

namespace App\Modules\Notifications\Application\Contracts;

use App\Modules\Notifications\Application\Data\NewNotificationChannel;
use App\Modules\Notifications\Application\Data\NotificationChannelRecord;
use App\Modules\Notifications\Domain\DeliveryErrorCode;
use DateTimeImmutable;

interface NotificationChannelRepository
{
    public function create(NewNotificationChannel $channel): NotificationChannelRecord;

    public function find(string $channelId): ?NotificationChannelRecord;

    public function findForUser(string $userId, string $channelId): ?NotificationChannelRecord;

    /**
     * @return list<NotificationChannelRecord>
     */
    public function forUser(string $userId): array;

    public function decryptSecret(string $channelId): ?string;

    public function updateSettings(
        string $channelId,
        string $name,
        bool $enabled,
        ?string $fallbackChannelId,
        ?string $plainSecret = null,
        bool $replaceSecret = false,
    ): NotificationChannelRecord;

    public function setVerificationToken(string $channelId, string $tokenHash, DateTimeImmutable $expiresAt): NotificationChannelRecord;

    public function verificationTokenHash(string $channelId): ?string;

    public function markVerified(string $channelId, DateTimeImmutable $verifiedAt): NotificationChannelRecord;

    public function saveDiscordDmChannelId(string $channelId, string $dmChannelId): NotificationChannelRecord;

    public function recordFailure(
        string $channelId,
        DeliveryErrorCode $code,
        string $sanitizedMessage,
        DateTimeImmutable $failedAt,
    ): NotificationChannelRecord;

    public function clearFailure(string $channelId): NotificationChannelRecord;

    public function deleteForUser(string $userId, string $channelId): bool;
}

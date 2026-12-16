<?php

namespace App\Modules\Notifications\Application\Data;

use App\Modules\Notifications\Domain\DeliveryMode;
use App\Modules\Notifications\Domain\NotificationEventType;
use DateTimeImmutable;

/**
 * Stored notification routing and rate-control rule for a user preset or source health.
 */
final readonly class NotificationRuleRecord
{
    /**
     * @param  list<NotificationEventType>  $eventTypes
     */
    public function __construct(
        public string $id,
        public string $userId,
        public ?string $rolePresetId,
        public string $channelId,
        public array $eventTypes,
        public int $minScore,
        public DeliveryMode $deliveryMode,
        public int $digestHour,
        public bool $quietHoursEnabled,
        public string $quietHoursStart,
        public string $quietHoursEnd,
        public string $quietHoursTimezone,
        public int $maxImmediatePerHour,
        public int $maxImmediatePerDay,
        public int $materialChangeCooldownMinutes,
        public bool $enabled,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    public function acceptsEventType(NotificationEventType $eventType): bool
    {
        return in_array($eventType, $this->eventTypes, true);
    }
}

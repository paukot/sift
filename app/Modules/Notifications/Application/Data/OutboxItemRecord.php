<?php

namespace App\Modules\Notifications\Application\Data;

use App\Modules\Notifications\Domain\DeliveryErrorCode;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Domain\OutboxStatus;
use DateTimeImmutable;

/**
 * Stored transactional outbox item awaiting or tracking Discord delivery.
 */
final readonly class OutboxItemRecord
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $id,
        public string $userId,
        public string $channelId,
        public ?string $ruleId,
        public ?string $clusterId,
        public ?string $presetVersionId,
        public ?string $sourceCode,
        public NotificationEventType $eventType,
        public string $eventVersion,
        public string $idempotencyKey,
        public OutboxStatus $status,
        public array $payload,
        public int $attempts,
        public ?DateTimeImmutable $notBefore,
        public ?DateTimeImmutable $sentAt,
        public ?string $providerMessageId,
        public ?DeliveryErrorCode $lastErrorCode,
        public ?string $lastErrorMessage,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    public function canRetry(): bool
    {
        return in_array($this->status, [
            OutboxStatus::PermanentFailure,
            OutboxStatus::RetryableFailure,
            OutboxStatus::DeferredQuietHours,
        ], true);
    }
}

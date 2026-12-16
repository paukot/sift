<?php

namespace App\Modules\Notifications\Application\Data;

use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Domain\OutboxStatus;
use DateTimeImmutable;

/**
 * Input payload for inserting a transactional outbox row if its idempotency key is new.
 */
final readonly class NewOutboxItem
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
        public ?DateTimeImmutable $notBefore = null,
    ) {}
}

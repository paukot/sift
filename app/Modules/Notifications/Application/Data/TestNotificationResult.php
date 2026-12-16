<?php

namespace App\Modules\Notifications\Application\Data;

/**
 * Outcome of sending an immediate diagnostic test notification on a channel.
 */
final readonly class TestNotificationResult
{
    public function __construct(
        public OutboxItemRecord $outbox,
        public ?DeliveryAttemptRecord $attempt,
        public bool $delivered,
    ) {}
}

<?php

namespace App\Modules\Notifications\Application\Contracts;

use App\Modules\Notifications\Application\Data\DeliveryAttemptRecord;
use App\Modules\Notifications\Application\Data\NewDeliveryAttempt;
use App\Modules\Notifications\Application\Data\NewOutboxItem;
use App\Modules\Notifications\Application\Data\OutboxItemRecord;
use App\Modules\Notifications\Domain\DeliveryErrorCode;
use DateTimeImmutable;

interface NotificationOutboxRepository
{
    /**
     * Insert an outbox entry only if its idempotency_key does not already exist.
     * Returns the inserted record, or null when a row with the same key exists.
     */
    public function insertIfAbsent(NewOutboxItem $item): ?OutboxItemRecord;

    public function find(string $outboxId): ?OutboxItemRecord;

    public function findForUser(string $userId, string $outboxId): ?OutboxItemRecord;

    public function findByIdempotencyKey(string $idempotencyKey): ?OutboxItemRecord;

    /**
     * Atomically transition a due outbox item into SENDING and return it, or null if not claimable.
     */
    public function claimForSending(string $outboxId, DateTimeImmutable $now): ?OutboxItemRecord;

    public function markSent(string $outboxId, string $providerMessageId, DateTimeImmutable $sentAt): void;

    public function markRetryableFailure(
        string $outboxId,
        int $attempts,
        DateTimeImmutable $nextAttemptAt,
        DeliveryErrorCode $errorCode,
        string $sanitizedError,
    ): void;

    public function markPermanentFailure(
        string $outboxId,
        int $attempts,
        DeliveryErrorCode $errorCode,
        string $sanitizedError,
    ): void;

    /**
     * Ids of items claimed before the cutoff that never reached an outcome: the
     * worker died mid-delivery, so whether the message arrived is unknown.
     *
     * @return list<string>
     */
    public function stuckSendingIds(DateTimeImmutable $claimedBefore): array;

    /**
     * Empties the payload of finished items created before the cutoff. The row
     * stays, because its idempotency key is what stops a second alert.
     */
    public function scrubPayloadsBefore(DateTimeImmutable $cutoff): int;

    /**
     * Empties every payload that links to a listing of the source, and stops
     * the ones not yet sent.
     */
    public function scrubForSource(string $sourceId): int;

    /**
     * Deletes delivery attempt records started before the cutoff.
     */
    public function deleteAttemptsBefore(DateTimeImmutable $cutoff): int;

    public function resetForRetry(string $userId, string $outboxId): ?OutboxItemRecord;

    public function recordAttempt(NewDeliveryAttempt $attempt): DeliveryAttemptRecord;

    /**
     * @return list<DeliveryAttemptRecord>
     */
    public function attemptsForOutbox(string $outboxId): array;

    /**
     * @return list<OutboxItemRecord>
     */
    public function recentForUser(string $userId, int $limit = 50, int $offset = 0): array;

    public function countForUser(string $userId): int;

    /**
     * When the rule last queued a message, or null when it never has.
     */
    public function lastCreatedAtForRule(string $ruleId): ?DateTimeImmutable;

    /**
     * @return list<string>
     */
    public function dueIds(DateTimeImmutable $now, int $limit = 100): array;

    public function countImmediateSince(string $userId, string $channelId, DateTimeImmutable $since): int;

    public function hasRecentMaterialChange(string $userId, string $channelId, string $clusterId, DateTimeImmutable $since): bool;

    public function hasNotificationForClusterAndPreset(string $userId, string $clusterId, string $presetVersionId): bool;
}

<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Contracts\NotificationOutboxRepository;
use App\Modules\Notifications\Application\Data\NewOutboxItem;
use App\Modules\Notifications\Application\Data\TestNotificationResult;
use App\Modules\Notifications\Domain\ChannelNotFound;
use App\Modules\Notifications\Domain\IdempotencyKey;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Domain\OutboxItemNotFound;
use App\Modules\Notifications\Domain\OutboxStatus;
use App\Shared\Clock\Clock;
use Illuminate\Support\Str;

/**
 * Enqueues and delivers a diagnostic test notification on a configured channel (docs/07, section 9).
 */
final readonly class SendTestNotification
{
    public function __construct(
        private NotificationChannelRepository $channels,
        private NotificationOutboxRepository $outbox,
        private DeliverOutboxItem $deliverer,
        private Clock $clock,
    ) {}

    public function __invoke(string $userId, string $channelId, string $notificationsUrl): TestNotificationResult
    {
        $channel = $this->channels->findForUser($userId, $channelId);
        if ($channel === null) {
            throw ChannelNotFound::withId($channelId);
        }

        $now = $this->clock->now()->toDateTimeImmutable();
        $outboxId = (string) Str::uuid7();
        $token = str_replace('-', '', $outboxId);

        $item = $this->outbox->insertIfAbsent(new NewOutboxItem(
            id: $outboxId,
            userId: $userId,
            channelId: $channel->id,
            ruleId: null,
            clusterId: null,
            presetVersionId: null,
            sourceCode: null,
            eventType: NotificationEventType::Test,
            eventVersion: '1',
            idempotencyKey: IdempotencyKey::forTest($userId, $channel->id, $token),
            status: OutboxStatus::Pending,
            payload: [
                'channel_name' => $channel->name,
                'sent_at_iso' => $now->format('c'),
                'app_notifications_url' => $notificationsUrl,
            ],
            notBefore: $now,
        ));

        $created = $item ?? $this->outbox->find($outboxId);
        if ($created === null) {
            throw OutboxItemNotFound::withId($outboxId);
        }

        $attempt = $this->deliverer->deliver($created->id);
        $refreshed = $this->outbox->find($created->id) ?? $created;

        return new TestNotificationResult(
            outbox: $refreshed,
            attempt: $attempt,
            delivered: $refreshed->status === OutboxStatus::Sent,
        );
    }
}

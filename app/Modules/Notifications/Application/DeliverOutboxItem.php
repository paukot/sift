<?php

namespace App\Modules\Notifications\Application;

use App\Modules\Notifications\Application\Contracts\ChannelDeliveryTransport;
use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Contracts\NotificationJobDispatcher;
use App\Modules\Notifications\Application\Contracts\NotificationOutboxRepository;
use App\Modules\Notifications\Application\Data\DeliveryAttemptRecord;
use App\Modules\Notifications\Application\Data\NewDeliveryAttempt;
use App\Modules\Notifications\Application\Data\NewOutboxItem;
use App\Modules\Notifications\Application\Data\NotificationChannelRecord;
use App\Modules\Notifications\Application\Data\OutboxItemRecord;
use App\Modules\Notifications\Domain\AttemptResult;
use App\Modules\Notifications\Domain\ChannelDeliveryFailed;
use App\Modules\Notifications\Domain\ChannelType;
use App\Modules\Notifications\Domain\DeliveryErrorCode;
use App\Modules\Notifications\Domain\IdempotencyKey;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Domain\OutboxStatus;
use App\Modules\Notifications\Domain\RetryBackoff;
use App\Shared\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Support\Str;

/**
 * Claims one due outbox item, delivers it through the configured transport,
 * and records sanitized attempt metadata, retry/permanent outcomes, and explicit DM fallback.
 */
final readonly class DeliverOutboxItem
{
    public function __construct(
        private NotificationOutboxRepository $outbox,
        private NotificationChannelRepository $channels,
        private OutboxMessageBuilder $messageBuilder,
        private ChannelDeliveryTransport $transport,
        private Clock $clock,
        private ?NotificationJobDispatcher $dispatcher = null,
    ) {}

    /**
     * Deliver one outbox item if it is currently due and claimable.
     * Returns the recorded attempt when an attempt was made, or null if not claimable.
     */
    public function deliver(string $outboxId): ?DeliveryAttemptRecord
    {
        $startedAt = $this->clock->now()->toDateTimeImmutable();
        $item = $this->outbox->claimForSending($outboxId, $startedAt);

        if ($item === null) {
            return null;
        }

        $attemptNumber = $item->attempts + 1;
        $channel = $this->channels->find($item->channelId);

        if ($channel === null || ! $channel->enabled) {
            return $this->failPermanently(
                item: $item,
                channel: $channel,
                attemptNumber: $attemptNumber,
                startedAt: $startedAt,
                code: DeliveryErrorCode::ChannelDisabled,
                message: 'Notification channel is disabled or missing.',
            );
        }

        if (! $channel->isVerified()) {
            return $this->failPermanently(
                item: $item,
                channel: $channel,
                attemptNumber: $attemptNumber,
                startedAt: $startedAt,
                code: DeliveryErrorCode::ChannelUnverified,
                message: 'Notification channel must be verified before delivery.',
            );
        }

        try {
            $message = $this->messageBuilder->build($item);
            $result = $this->transport->deliver($channel, $message);
            $finishedAt = $this->clock->now()->toDateTimeImmutable();

            $this->outbox->markSent($item->id, $result->receipt->messageId, $finishedAt);
            $this->channels->clearFailure($channel->id);

            return $this->outbox->recordAttempt(new NewDeliveryAttempt(
                id: (string) Str::uuid7(),
                outboxId: $item->id,
                attemptNumber: $attemptNumber,
                startedAt: $startedAt,
                finishedAt: $finishedAt,
                result: $result->receipt->duplicate ? AttemptResult::Duplicate : AttemptResult::Sent,
                httpStatus: $result->httpStatus,
                providerMessageId: $result->receipt->messageId,
                responseMetadata: $result->responseMetadata,
            ));
        } catch (ChannelDeliveryFailed $failure) {
            $finishedAt = $this->clock->now()->toDateTimeImmutable();

            if ($failure->retryable && RetryBackoff::canRetry($attemptNumber)) {
                $delaySeconds = RetryBackoff::delaySeconds($attemptNumber, $failure->retryAfterSeconds);
                $nextAttemptAt = $finishedAt->modify('+'.$delaySeconds.' seconds');

                $this->outbox->markRetryableFailure(
                    $item->id,
                    $attemptNumber,
                    $nextAttemptAt,
                    $failure->errorCode,
                    $failure->getMessage(),
                );

                return $this->outbox->recordAttempt(new NewDeliveryAttempt(
                    id: (string) Str::uuid7(),
                    outboxId: $item->id,
                    attemptNumber: $attemptNumber,
                    startedAt: $startedAt,
                    finishedAt: $finishedAt,
                    result: AttemptResult::RetryableFailure,
                    httpStatus: $failure->httpStatus,
                    retryAfterSeconds: $failure->retryAfterSeconds,
                    errorCode: $failure->errorCode,
                    sanitizedError: $failure->getMessage(),
                    responseMetadata: $failure->responseMetadata,
                ));
            }

            return $this->failPermanently(
                item: $item,
                channel: $channel,
                attemptNumber: $attemptNumber,
                startedAt: $startedAt,
                code: $failure->errorCode,
                message: $failure->getMessage(),
                httpStatus: $failure->httpStatus,
                retryAfterSeconds: $failure->retryAfterSeconds,
                responseMetadata: $failure->responseMetadata,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $responseMetadata
     */
    private function failPermanently(
        OutboxItemRecord $item,
        ?NotificationChannelRecord $channel,
        int $attemptNumber,
        DateTimeImmutable $startedAt,
        DeliveryErrorCode $code,
        string $message,
        ?int $httpStatus = null,
        ?int $retryAfterSeconds = null,
        array $responseMetadata = [],
    ): DeliveryAttemptRecord {
        $finishedAt = $this->clock->now()->toDateTimeImmutable();

        $this->outbox->markPermanentFailure($item->id, $attemptNumber, $code, $message);

        if ($channel !== null) {
            $this->channels->recordFailure($channel->id, $code, $message, $finishedAt);
            $this->enqueueExplicitFallback($item, $channel, $finishedAt);
        }

        return $this->outbox->recordAttempt(new NewDeliveryAttempt(
            id: (string) Str::uuid7(),
            outboxId: $item->id,
            attemptNumber: $attemptNumber,
            startedAt: $startedAt,
            finishedAt: $finishedAt,
            result: AttemptResult::PermanentFailure,
            httpStatus: $httpStatus,
            retryAfterSeconds: $retryAfterSeconds,
            errorCode: $code,
            sanitizedError: $message,
            responseMetadata: $responseMetadata,
        ));
    }

    /**
     * Reroute a permanently failed DM notification ONLY when the user explicitly
     * configured an enabled, verified Discord webhook fallback channel (docs/07, section 10).
     */
    private function enqueueExplicitFallback(
        OutboxItemRecord $item,
        NotificationChannelRecord $channel,
        DateTimeImmutable $now,
    ): void {
        if ($channel->type !== ChannelType::DiscordDm || $channel->fallbackChannelId === null) {
            return;
        }

        if ($item->eventType === NotificationEventType::Test || str_contains($item->idempotencyKey, ':fb:')) {
            return;
        }

        $fallback = $this->channels->findForUser($item->userId, $channel->fallbackChannelId);
        if ($fallback === null || $fallback->type !== ChannelType::DiscordWebhook || ! $fallback->enabled || ! $fallback->isVerified()) {
            return;
        }

        $fallbackOutbox = $this->outbox->insertIfAbsent(new NewOutboxItem(
            id: (string) Str::uuid7(),
            userId: $item->userId,
            channelId: $fallback->id,
            ruleId: $item->ruleId,
            clusterId: $item->clusterId,
            presetVersionId: $item->presetVersionId,
            sourceCode: $item->sourceCode,
            eventType: $item->eventType,
            eventVersion: $item->eventVersion,
            idempotencyKey: IdempotencyKey::forFallback($item->idempotencyKey, $fallback->id),
            status: OutboxStatus::Pending,
            payload: $item->payload,
            notBefore: $now,
        ));

        if ($fallbackOutbox !== null && $this->dispatcher !== null) {
            $this->dispatcher->dispatch($fallbackOutbox->id);
        }
    }
}

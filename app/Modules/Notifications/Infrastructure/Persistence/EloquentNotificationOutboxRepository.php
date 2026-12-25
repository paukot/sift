<?php

namespace App\Modules\Notifications\Infrastructure\Persistence;

use App\Modules\Notifications\Application\Contracts\NotificationOutboxRepository;
use App\Modules\Notifications\Application\Data\DeliveryAttemptRecord;
use App\Modules\Notifications\Application\Data\NewDeliveryAttempt;
use App\Modules\Notifications\Application\Data\NewOutboxItem;
use App\Modules\Notifications\Application\Data\OutboxItemRecord;
use App\Modules\Notifications\Domain\AttemptResult;
use App\Modules\Notifications\Domain\DeliveryErrorCode;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Domain\OutboxStatus;
use App\Modules\Notifications\Domain\SecretRedactor;
use App\Modules\Notifications\Infrastructure\Models\NotificationDeliveryAttemptModel;
use App\Modules\Notifications\Infrastructure\Models\NotificationOutboxModel;
use App\Shared\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final readonly class EloquentNotificationOutboxRepository implements NotificationOutboxRepository
{
    public function __construct(private Clock $clock) {}

    public function insertIfAbsent(NewOutboxItem $item): ?OutboxItemRecord
    {
        $now = $this->clock->now();

        $inserted = NotificationOutboxModel::query()->insertOrIgnore([
            'id' => $item->id,
            'user_id' => $item->userId,
            'channel_id' => $item->channelId,
            'rule_id' => $item->ruleId,
            'cluster_id' => $item->clusterId,
            'preset_version_id' => $item->presetVersionId,
            'source_code' => $item->sourceCode,
            'event_type' => $item->eventType->value,
            'event_version' => $item->eventVersion,
            'idempotency_key' => $item->idempotencyKey,
            'status' => $item->status->value,
            'payload' => json_encode(SecretRedactor::redactArray($item->payload), JSON_THROW_ON_ERROR),
            'attempts' => 0,
            'not_before' => $item->notBefore?->format('Y-m-d H:i:sP'),
            'created_at' => $now->format('Y-m-d H:i:sP'),
            'updated_at' => $now->format('Y-m-d H:i:sP'),
        ]);

        if ($inserted === 0) {
            return null;
        }

        return $this->find($item->id);
    }

    public function find(string $outboxId): ?OutboxItemRecord
    {
        $model = NotificationOutboxModel::query()->find($outboxId);

        return $model === null ? null : $this->toOutboxRecord($model);
    }

    public function findForUser(string $userId, string $outboxId): ?OutboxItemRecord
    {
        $model = NotificationOutboxModel::query()
            ->where('user_id', $userId)
            ->find($outboxId);

        return $model === null ? null : $this->toOutboxRecord($model);
    }

    public function findByIdempotencyKey(string $idempotencyKey): ?OutboxItemRecord
    {
        $model = NotificationOutboxModel::query()
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        return $model === null ? null : $this->toOutboxRecord($model);
    }

    public function claimForSending(string $outboxId, DateTimeImmutable $now): ?OutboxItemRecord
    {
        $updated = NotificationOutboxModel::query()
            ->whereKey($outboxId)
            ->whereIn('status', [
                OutboxStatus::Pending->value,
                OutboxStatus::DeferredQuietHours->value,
                OutboxStatus::RetryableFailure->value,
            ])
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('not_before')
                    ->orWhere('not_before', '<=', $now);
            })
            ->update([
                'status' => OutboxStatus::Sending->value,
                'updated_at' => $now,
            ]);

        if ($updated === 0) {
            return null;
        }

        return $this->find($outboxId);
    }

    public function markSent(string $outboxId, string $providerMessageId, DateTimeImmutable $sentAt): void
    {
        NotificationOutboxModel::query()
            ->whereKey($outboxId)
            ->update([
                'status' => OutboxStatus::Sent->value,
                'provider_message_id' => $providerMessageId,
                'sent_at' => $sentAt,
                'last_error_code' => null,
                'last_error_message' => null,
                'updated_at' => $this->clock->now(),
            ]);
    }

    public function markRetryableFailure(
        string $outboxId,
        int $attempts,
        DateTimeImmutable $nextAttemptAt,
        DeliveryErrorCode $errorCode,
        string $sanitizedError,
    ): void {
        NotificationOutboxModel::query()
            ->whereKey($outboxId)
            ->update([
                'status' => OutboxStatus::RetryableFailure->value,
                'attempts' => $attempts,
                'not_before' => $nextAttemptAt,
                'last_error_code' => $errorCode->value,
                'last_error_message' => SecretRedactor::redact($sanitizedError),
                'updated_at' => $this->clock->now(),
            ]);
    }

    public function markPermanentFailure(
        string $outboxId,
        int $attempts,
        DeliveryErrorCode $errorCode,
        string $sanitizedError,
    ): void {
        NotificationOutboxModel::query()
            ->whereKey($outboxId)
            ->update([
                'status' => OutboxStatus::PermanentFailure->value,
                'attempts' => $attempts,
                'last_error_code' => $errorCode->value,
                'last_error_message' => SecretRedactor::redact($sanitizedError),
                'updated_at' => $this->clock->now(),
            ]);
    }

    public function stuckSendingIds(DateTimeImmutable $claimedBefore): array
    {
        return array_values(NotificationOutboxModel::query()
            ->where('status', OutboxStatus::Sending->value)
            ->where('updated_at', '<', $claimedBefore)
            ->orderBy('created_at')
            ->pluck('id')
            ->all());
    }

    public function scrubPayloadsBefore(DateTimeImmutable $cutoff): int
    {
        return NotificationOutboxModel::query()
            ->whereIn('status', [OutboxStatus::Sent->value, OutboxStatus::PermanentFailure->value])
            ->where('created_at', '<', $cutoff)
            ->whereRaw("payload <> '{}'::jsonb AND payload <> '[]'::jsonb")
            ->update(['payload' => '{}', 'updated_at' => $this->clock->now()]);
    }

    public function scrubForSource(string $sourceId): int
    {
        $linksToSource = 'EXISTS (SELECT 1 FROM source_listings l WHERE l.source_id = ? AND position(l.canonical_url in notification_outbox.payload::text) > 0)';
        $now = $this->clock->now();

        $stopped = NotificationOutboxModel::query()
            ->whereNotIn('status', [OutboxStatus::Sent->value, OutboxStatus::PermanentFailure->value])
            ->whereRaw($linksToSource, [$sourceId])
            ->update([
                'status' => OutboxStatus::PermanentFailure->value,
                'payload' => '{}',
                'last_error_code' => DeliveryErrorCode::ContentPurged->value,
                'last_error_message' => 'The source was revoked before this was sent.',
                'updated_at' => $now,
            ]);

        return $stopped + NotificationOutboxModel::query()
            ->whereRaw($linksToSource, [$sourceId])
            ->update(['payload' => '{}', 'updated_at' => $now]);
    }

    public function deleteAttemptsBefore(DateTimeImmutable $cutoff): int
    {
        return DB::table('notification_delivery_attempts')->where('started_at', '<', $cutoff)->delete();
    }

    public function resetForRetry(string $userId, string $outboxId): ?OutboxItemRecord
    {
        $now = $this->clock->now();

        $updated = NotificationOutboxModel::query()
            ->where('user_id', $userId)
            ->whereKey($outboxId)
            ->whereRaw("payload <> '{}'::jsonb AND payload <> '[]'::jsonb")
            ->whereIn('status', [
                OutboxStatus::RetryableFailure->value,
                OutboxStatus::PermanentFailure->value,
                OutboxStatus::DeferredQuietHours->value,
            ])
            ->update([
                'status' => OutboxStatus::Pending->value,
                'not_before' => $now,
                'last_error_code' => null,
                'last_error_message' => null,
                'updated_at' => $now,
            ]);

        if ($updated === 0) {
            return null;
        }

        return $this->findForUser($userId, $outboxId);
    }

    public function recordAttempt(NewDeliveryAttempt $attempt): DeliveryAttemptRecord
    {
        /** @var NotificationDeliveryAttemptModel $model */
        $model = NotificationDeliveryAttemptModel::query()->create([
            'id' => $attempt->id,
            'outbox_id' => $attempt->outboxId,
            'attempt_number' => $attempt->attemptNumber,
            'started_at' => $attempt->startedAt,
            'finished_at' => $attempt->finishedAt,
            'result' => $attempt->result->value,
            'http_status' => $attempt->httpStatus,
            'provider_message_id' => $attempt->providerMessageId,
            'retry_after_seconds' => $attempt->retryAfterSeconds,
            'error_code' => $attempt->errorCode?->value,
            'sanitized_error' => $attempt->sanitizedError !== null ? SecretRedactor::redact($attempt->sanitizedError) : null,
            'response_metadata' => SecretRedactor::redactArray($attempt->responseMetadata),
            'created_at' => $this->clock->now(),
        ]);

        return $this->toAttemptRecord($model);
    }

    public function attemptsForOutbox(string $outboxId): array
    {
        return array_values(
            NotificationDeliveryAttemptModel::query()
                ->where('outbox_id', $outboxId)
                ->orderBy('attempt_number')
                ->get()
                ->map(fn (NotificationDeliveryAttemptModel $model): DeliveryAttemptRecord => $this->toAttemptRecord($model))
                ->all(),
        );
    }

    public function recentForUser(string $userId, int $limit = 50, int $offset = 0): array
    {
        return array_values(
            NotificationOutboxModel::query()
                ->where('user_id', $userId)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->offset($offset)
                ->limit($limit)
                ->get()
                ->map(fn (NotificationOutboxModel $model): OutboxItemRecord => $this->toOutboxRecord($model))
                ->all(),
        );
    }

    public function lastCreatedAtForRule(string $ruleId): ?DateTimeImmutable
    {
        return NotificationOutboxModel::query()->where('rule_id', $ruleId)->latest('created_at')->first()?->created_at->toDateTimeImmutable();
    }

    public function countForUser(string $userId): int
    {
        return NotificationOutboxModel::query()->where('user_id', $userId)->count();
    }

    public function dueIds(DateTimeImmutable $now, int $limit = 100): array
    {
        return array_values(
            NotificationOutboxModel::query()
                ->whereIn('status', [
                    OutboxStatus::Pending->value,
                    OutboxStatus::DeferredQuietHours->value,
                    OutboxStatus::RetryableFailure->value,
                ])
                ->where(function (Builder $query) use ($now): void {
                    $query->whereNull('not_before')
                        ->orWhere('not_before', '<=', $now);
                })
                ->orderBy('not_before')
                ->orderBy('created_at')
                ->limit($limit)
                ->pluck('id')
                ->all(),
        );
    }

    public function countImmediateSince(string $userId, string $channelId, DateTimeImmutable $since): int
    {
        return NotificationOutboxModel::query()
            ->where('user_id', $userId)
            ->where('channel_id', $channelId)
            ->whereIn('event_type', [
                NotificationEventType::NewMatch->value,
                NotificationEventType::MaterialChange->value,
            ])
            ->whereNotIn('status', [
                OutboxStatus::SuppressedDuplicate->value,
                OutboxStatus::SuppressedCooldown->value,
            ])
            ->where('created_at', '>=', $since)
            ->count();
    }

    public function hasRecentMaterialChange(string $userId, string $channelId, string $clusterId, DateTimeImmutable $since): bool
    {
        return NotificationOutboxModel::query()
            ->where('user_id', $userId)
            ->where('channel_id', $channelId)
            ->where('cluster_id', $clusterId)
            ->where('event_type', NotificationEventType::MaterialChange->value)
            ->whereIn('status', [
                OutboxStatus::Pending->value,
                OutboxStatus::DeferredQuietHours->value,
                OutboxStatus::Sending->value,
                OutboxStatus::Sent->value,
                OutboxStatus::RetryableFailure->value,
            ])
            ->where('created_at', '>=', $since)
            ->exists();
    }

    public function hasNotificationForClusterAndPreset(string $userId, string $clusterId, string $presetVersionId): bool
    {
        return NotificationOutboxModel::query()
            ->where('user_id', $userId)
            ->where(static fn (Builder $vacancy): Builder => $vacancy
                ->where('cluster_id', $clusterId)
                ->orWhereIn('cluster_id', DB::table('job_clusters')->select('id')->where('merged_into_cluster_id', $clusterId)))
            ->where('preset_version_id', $presetVersionId)
            ->where('event_type', NotificationEventType::NewMatch->value)
            ->whereNotIn('status', [
                OutboxStatus::SuppressedDuplicate->value,
                OutboxStatus::SuppressedCooldown->value,
            ])
            ->exists();
    }

    private function toOutboxRecord(NotificationOutboxModel $model): OutboxItemRecord
    {
        return new OutboxItemRecord(
            id: $model->id,
            userId: $model->user_id,
            channelId: $model->channel_id,
            ruleId: $model->rule_id,
            clusterId: $model->cluster_id,
            presetVersionId: $model->preset_version_id,
            sourceCode: $model->source_code,
            eventType: NotificationEventType::from($model->event_type),
            eventVersion: $model->event_version,
            idempotencyKey: $model->idempotency_key,
            status: OutboxStatus::from($model->status),
            payload: $model->payload,
            attempts: $model->attempts,
            notBefore: $model->not_before?->toDateTimeImmutable(),
            sentAt: $model->sent_at?->toDateTimeImmutable(),
            providerMessageId: $model->provider_message_id,
            lastErrorCode: $model->last_error_code !== null ? DeliveryErrorCode::from($model->last_error_code) : null,
            lastErrorMessage: $model->last_error_message,
            createdAt: $model->created_at->toDateTimeImmutable(),
            updatedAt: $model->updated_at->toDateTimeImmutable(),
        );
    }

    private function toAttemptRecord(NotificationDeliveryAttemptModel $model): DeliveryAttemptRecord
    {
        return new DeliveryAttemptRecord(
            id: $model->id,
            outboxId: $model->outbox_id,
            attemptNumber: $model->attempt_number,
            startedAt: $model->started_at->toDateTimeImmutable(),
            finishedAt: $model->finished_at->toDateTimeImmutable(),
            result: AttemptResult::from($model->result),
            httpStatus: $model->http_status,
            providerMessageId: $model->provider_message_id,
            retryAfterSeconds: $model->retry_after_seconds,
            errorCode: $model->error_code !== null ? DeliveryErrorCode::from($model->error_code) : null,
            sanitizedError: $model->sanitized_error,
            responseMetadata: $model->response_metadata,
            createdAt: $model->created_at->toDateTimeImmutable(),
        );
    }
}

<?php

namespace App\Modules\Notifications\Infrastructure\Persistence;

use App\Modules\Notifications\Application\ChannelNotFound;
use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Data\NewNotificationChannel;
use App\Modules\Notifications\Application\Data\NotificationChannelRecord;
use App\Modules\Notifications\Domain\ChannelType;
use App\Modules\Notifications\Domain\DeliveryErrorCode;
use App\Modules\Notifications\Domain\SecretRedactor;
use App\Modules\Notifications\Infrastructure\Models\NotificationChannelModel;
use App\Shared\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Support\Facades\Crypt;

final readonly class EloquentNotificationChannelRepository implements NotificationChannelRepository
{
    public function __construct(private Clock $clock) {}

    public function create(NewNotificationChannel $channel): NotificationChannelRecord
    {
        $now = $this->clock->now();

        /** @var NotificationChannelModel $model */
        $model = NotificationChannelModel::query()->create([
            'id' => $channel->id,
            'user_id' => $channel->userId,
            'type' => $channel->type->value,
            'name' => $channel->name,
            'discord_user_id' => $channel->discordUserId,
            'discord_dm_channel_id' => $channel->discordDmChannelId,
            'encrypted_secret' => $channel->plainSecret !== null ? Crypt::encryptString($channel->plainSecret) : null,
            'verification_token_hash' => $channel->verificationTokenHash,
            'verification_expires_at' => $channel->verificationExpiresAt,
            'verified_at' => $channel->verifiedAt,
            'enabled' => $channel->enabled,
            'fallback_channel_id' => $channel->fallbackChannelId,
            'configuration' => $channel->configuration,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->toRecord($model);
    }

    public function find(string $channelId): ?NotificationChannelRecord
    {
        $model = NotificationChannelModel::query()->find($channelId);

        return $model === null ? null : $this->toRecord($model);
    }

    public function findForUser(string $userId, string $channelId): ?NotificationChannelRecord
    {
        $model = NotificationChannelModel::query()
            ->where('user_id', $userId)
            ->find($channelId);

        return $model === null ? null : $this->toRecord($model);
    }

    public function forUser(string $userId): array
    {
        return array_values(
            NotificationChannelModel::query()
                ->where('user_id', $userId)
                ->orderBy('created_at')
                ->orderBy('id')
                ->get()
                ->map(fn (NotificationChannelModel $model): NotificationChannelRecord => $this->toRecord($model))
                ->all(),
        );
    }

    public function decryptSecret(string $channelId): ?string
    {
        $model = NotificationChannelModel::query()->find($channelId);

        if ($model === null || $model->encrypted_secret === null || $model->encrypted_secret === '') {
            return null;
        }

        return Crypt::decryptString($model->encrypted_secret);
    }

    public function updateSettings(
        string $channelId,
        string $name,
        bool $enabled,
        ?string $fallbackChannelId,
        ?string $plainSecret = null,
        bool $replaceSecret = false,
    ): NotificationChannelRecord {
        $model = NotificationChannelModel::query()->find($channelId);

        if ($model === null) {
            throw ChannelNotFound::withId($channelId);
        }

        $attributes = [
            'name' => $name,
            'enabled' => $enabled,
            'fallback_channel_id' => $fallbackChannelId,
            'updated_at' => $this->clock->now(),
        ];

        if ($replaceSecret) {
            $attributes['encrypted_secret'] = $plainSecret !== null ? Crypt::encryptString($plainSecret) : null;
        }

        $model->forceFill($attributes)->save();

        return $this->toRecord($model);
    }

    public function setVerificationToken(string $channelId, string $tokenHash, DateTimeImmutable $expiresAt): NotificationChannelRecord
    {
        $model = NotificationChannelModel::query()->find($channelId);

        if ($model === null) {
            throw ChannelNotFound::withId($channelId);
        }

        $model->forceFill([
            'verification_token_hash' => $tokenHash,
            'verification_expires_at' => $expiresAt,
            'verified_at' => null,
            'updated_at' => $this->clock->now(),
        ])->save();

        return $this->toRecord($model);
    }

    public function verificationTokenHash(string $channelId): ?string
    {
        $model = NotificationChannelModel::query()->find($channelId);

        return $model?->verification_token_hash;
    }

    public function markVerified(string $channelId, DateTimeImmutable $verifiedAt): NotificationChannelRecord
    {
        $model = NotificationChannelModel::query()->find($channelId);

        if ($model === null) {
            throw ChannelNotFound::withId($channelId);
        }

        $model->forceFill([
            'verified_at' => $verifiedAt,
            'verification_token_hash' => null,
            'verification_expires_at' => null,
            'last_error_code' => null,
            'last_error_message' => null,
            'last_failed_at' => null,
            'updated_at' => $this->clock->now(),
        ])->save();

        return $this->toRecord($model);
    }

    public function saveDiscordDmChannelId(string $channelId, string $dmChannelId): NotificationChannelRecord
    {
        $model = NotificationChannelModel::query()->find($channelId);

        if ($model === null) {
            throw ChannelNotFound::withId($channelId);
        }

        $model->forceFill([
            'discord_dm_channel_id' => $dmChannelId,
            'updated_at' => $this->clock->now(),
        ])->save();

        return $this->toRecord($model);
    }

    public function recordFailure(
        string $channelId,
        DeliveryErrorCode $code,
        string $sanitizedMessage,
        DateTimeImmutable $failedAt,
    ): NotificationChannelRecord {
        $model = NotificationChannelModel::query()->find($channelId);

        if ($model === null) {
            throw ChannelNotFound::withId($channelId);
        }

        $model->forceFill([
            'last_error_code' => $code->value,
            'last_error_message' => SecretRedactor::redact($sanitizedMessage),
            'last_failed_at' => $failedAt,
            'updated_at' => $this->clock->now(),
        ])->save();

        return $this->toRecord($model);
    }

    public function clearFailure(string $channelId): NotificationChannelRecord
    {
        $model = NotificationChannelModel::query()->find($channelId);

        if ($model === null) {
            throw ChannelNotFound::withId($channelId);
        }

        $model->forceFill([
            'last_error_code' => null,
            'last_error_message' => null,
            'last_failed_at' => null,
            'updated_at' => $this->clock->now(),
        ])->save();

        return $this->toRecord($model);
    }

    public function deleteForUser(string $userId, string $channelId): bool
    {
        return NotificationChannelModel::query()
            ->where('user_id', $userId)
            ->whereKey($channelId)
            ->delete() > 0;
    }

    private function toRecord(NotificationChannelModel $model): NotificationChannelRecord
    {
        return new NotificationChannelRecord(
            id: $model->id,
            userId: $model->user_id,
            type: ChannelType::from($model->type),
            name: $model->name,
            discordUserId: $model->discord_user_id,
            discordDmChannelId: $model->discord_dm_channel_id,
            hasSecret: $model->encrypted_secret !== null && $model->encrypted_secret !== '',
            hasPendingVerification: $model->verification_token_hash !== null && $model->verified_at === null,
            verificationExpiresAt: $model->verification_expires_at?->toDateTimeImmutable(),
            verifiedAt: $model->verified_at?->toDateTimeImmutable(),
            enabled: $model->enabled,
            fallbackChannelId: $model->fallback_channel_id,
            lastErrorCode: $model->last_error_code !== null ? DeliveryErrorCode::from($model->last_error_code) : null,
            lastErrorMessage: $model->last_error_message,
            lastFailedAt: $model->last_failed_at?->toDateTimeImmutable(),
            configuration: $model->configuration,
            createdAt: $model->created_at->toDateTimeImmutable(),
            updatedAt: $model->updated_at->toDateTimeImmutable(),
        );
    }
}

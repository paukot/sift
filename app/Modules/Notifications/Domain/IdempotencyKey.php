<?php

namespace App\Modules\Notifications\Domain;

use InvalidArgumentException;

/**
 * Deterministic idempotency keys matching the outbox and gateway contract (docs/07, section 7).
 */
final class IdempotencyKey
{
    public const MAX_LENGTH = 255;

    /**
     * Build the idempotency key for a cluster match or material-change alert.
     */
    public static function forMatch(
        string $userId,
        string $channelId,
        string $clusterId,
        string $presetVersionId,
        NotificationEventType $eventType,
        string $eventVersion,
    ): string {
        return self::normalize(sprintf(
            'u:%s:ch:%s:cl:%s:pv:%s:%s:%s',
            self::clean($userId),
            self::clean($channelId),
            self::clean($clusterId),
            self::clean($presetVersionId),
            self::clean($eventType->value),
            self::clean($eventVersion),
        ));
    }

    /**
     * Build the idempotency key for a sustained source-health warning.
     */
    public static function forSourceHealth(
        string $userId,
        string $channelId,
        string $sourceCode,
        string $windowBucket,
    ): string {
        return self::normalize(sprintf(
            'u:%s:ch:%s:src:%s:source_health:%s',
            self::clean($userId),
            self::clean($channelId),
            self::clean($sourceCode),
            self::clean($windowBucket),
        ));
    }

    /**
     * Build the idempotency key for an hourly batch or daily digest delivery.
     */
    public static function forDigest(
        string $userId,
        string $channelId,
        string $ruleId,
        DeliveryMode $mode,
        string $windowBucket,
    ): string {
        return self::normalize(sprintf(
            'u:%s:ch:%s:r:%s:%s:%s',
            self::clean($userId),
            self::clean($channelId),
            self::clean($ruleId),
            self::clean($mode->value),
            self::clean($windowBucket),
        ));
    }

    /**
     * Build the idempotency key when explicitly falling back from a failed DM channel to a webhook channel.
     */
    public static function forFallback(string $originalKey, string $fallbackChannelId): string
    {
        return self::normalize(sprintf(
            '%s:fb:%s',
            self::clean($originalKey),
            self::clean($fallbackChannelId),
        ));
    }

    /**
     * Build the idempotency key for a diagnostic test notification.
     */
    public static function forTest(string $userId, string $channelId, string $token): string
    {
        return self::normalize(sprintf(
            'u:%s:ch:%s:test:%s',
            self::clean($userId),
            self::clean($channelId),
            self::clean($token),
        ));
    }

    private static function clean(string $part): string
    {
        $cleaned = preg_replace('/[^A-Za-z0-9:_\-.]/', '_', trim($part));

        if ($cleaned === null || $cleaned === '') {
            throw new InvalidArgumentException('Idempotency key segments must be non-empty.');
        }

        return $cleaned;
    }

    private static function normalize(string $candidate): string
    {
        if (strlen($candidate) <= self::MAX_LENGTH) {
            return $candidate;
        }

        $digest = substr(hash('sha256', $candidate), 0, 32);
        $prefix = substr($candidate, 0, self::MAX_LENGTH - 33);

        return $prefix.':'.$digest;
    }
}

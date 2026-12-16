<?php

namespace Tests\Unit\Notifications;

use App\Modules\Notifications\Domain\DeliveryMode;
use App\Modules\Notifications\Domain\IdempotencyKey;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Domain\QuietHoursWindow;
use App\Modules\Notifications\Domain\RetryBackoff;
use App\Modules\Notifications\Domain\SecretRedactor;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class NotificationDomainTest extends TestCase
{
    public function test_idempotency_keys_follow_documented_shape_and_caps_length(): void
    {
        $matchKey = IdempotencyKey::forMatch(
            'user-1',
            'channel-1',
            'cluster-1',
            'preset-v1',
            NotificationEventType::NewMatch,
            '1',
        );

        $this->assertSame('u:user-1:ch:channel-1:cl:cluster-1:pv:preset-v1:new_match:1', $matchKey);

        $longKey = IdempotencyKey::forFallback(
            str_repeat('a', 240),
            'channel-9999999999999999999999',
        );

        $this->assertLessThanOrEqual(IdempotencyKey::MAX_LENGTH, strlen($longKey));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9:_\-.]{1,255}$/', $longKey);

        $healthKey = IdempotencyKey::forSourceHealth('user-1', 'channel-1', 'pracuj_pl', '2026121601');
        $this->assertSame('u:user-1:ch:channel-1:src:pracuj_pl:source_health:2026121601', $healthKey);

        $digestKey = IdempotencyKey::forDigest('user-1', 'channel-1', 'rule-1', DeliveryMode::DailyDigest, '2026-12-16');
        $this->assertSame('u:user-1:ch:channel-1:r:rule-1:daily_digest:2026-12-16', $digestKey);
    }

    public function test_quiet_hours_overnight_window_evaluates_in_warsaw_timezone(): void
    {
        $window = new QuietHoursWindow('22:00', '07:00', 'Europe/Warsaw');

        // Winter in Warsaw is UTC+1: 21:30 UTC is 22:30 CET (quiet).
        $insideNight = new DateTimeImmutable('2026-12-15T21:30:00Z');
        $this->assertTrue($window->isQuiet($insideNight));
        $this->assertSame('2026-12-16T06:00:00+00:00', $window->nextAllowedAt($insideNight)->format('c'));

        // 06:15 UTC is 07:15 CET (allowed).
        $outsideMorning = new DateTimeImmutable('2026-12-16T06:15:00Z');
        $this->assertFalse($window->isQuiet($outsideMorning));
        $this->assertSame('2026-12-16T06:15:00+00:00', $window->nextAllowedAt($outsideMorning)->format('c'));

        // Summer CEST is UTC+2: 20:15 UTC is 22:15 CEST -> releases at 07:00 CEST (05:00 UTC).
        $summerNight = new DateTimeImmutable('2026-07-15T20:15:00Z');
        $this->assertTrue($window->isQuiet($summerNight));
        $this->assertSame('2026-07-16T05:00:00+00:00', $window->nextAllowedAt($summerNight)->format('c'));
    }

    public function test_quiet_hours_daytime_and_zero_length_windows(): void
    {
        $daytime = new QuietHoursWindow('13:00', '15:00', 'UTC');
        $this->assertTrue($daytime->isQuiet(new DateTimeImmutable('2026-12-16T13:30:00Z')));
        $this->assertSame('2026-12-16T15:00:00+00:00', $daytime->nextAllowedAt(new DateTimeImmutable('2026-12-16T13:30:00Z'))->format('c'));
        $this->assertFalse($daytime->isQuiet(new DateTimeImmutable('2026-12-16T15:00:00Z')));

        $disabled = new QuietHoursWindow('00:00', '00:00', 'UTC');
        $this->assertFalse($disabled->isQuiet(new DateTimeImmutable('2026-12-16T00:00:00Z')));
    }

    public function test_quiet_hours_rejects_invalid_format(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new QuietHoursWindow('25:00', '07:00', 'UTC');
    }

    public function test_retry_backoff_bounds_and_honors_retry_after(): void
    {
        $this->assertTrue(RetryBackoff::canRetry(1));
        $this->assertTrue(RetryBackoff::canRetry(4));
        $this->assertFalse(RetryBackoff::canRetry(5));

        $this->assertSame(30, RetryBackoff::delaySeconds(1));
        $this->assertSame(120, RetryBackoff::delaySeconds(2));
        $this->assertSame(600, RetryBackoff::delaySeconds(2, 600));
        $this->assertSame(3600, RetryBackoff::delaySeconds(3, 9999));
    }

    public function test_secret_redactor_scrubs_tokens_and_webhook_urls(): void
    {
        $raw = 'POST https://discord.com/api/webhooks/123456789/secretTokenValue999 with Authorization: Bot my-secret-bot-token failed';
        $redacted = SecretRedactor::redact($raw, ['custom-secret-key']);

        $this->assertStringNotContainsString('secretTokenValue999', $redacted);
        $this->assertStringNotContainsString('my-secret-bot-token', $redacted);
        $this->assertStringContainsString('[REDACTED]', $redacted);

        $nested = SecretRedactor::redactArray([
            'error' => 'Bearer abcdef1234567890 failed',
            'nested' => ['url' => 'https://discordapp.com/api/webhooks/42/secretPart'],
        ]);

        $this->assertSame([
            'error' => 'Bearer [REDACTED] failed',
            'nested' => ['url' => 'https://discord.com/api/webhooks/[REDACTED]/[REDACTED]'],
        ], $nested);
    }
}

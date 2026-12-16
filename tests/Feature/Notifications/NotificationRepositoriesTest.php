<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Contracts\NotificationOutboxRepository;
use App\Modules\Notifications\Application\Contracts\NotificationRuleRepository;
use App\Modules\Notifications\Application\Data\NewDeliveryAttempt;
use App\Modules\Notifications\Application\Data\NewNotificationChannel;
use App\Modules\Notifications\Application\Data\NewNotificationRule;
use App\Modules\Notifications\Application\Data\NewOutboxItem;
use App\Modules\Notifications\Domain\AttemptResult;
use App\Modules\Notifications\Domain\ChannelType;
use App\Modules\Notifications\Domain\DeliveryErrorCode;
use App\Modules\Notifications\Domain\DeliveryMode;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Domain\OutboxStatus;
use Database\Seeders\AdminSeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class NotificationRepositoriesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::query()->sole();
    }

    public function test_channel_encrypts_webhook_secret_at_rest_and_roundtrips_settings(): void
    {
        $this->seed(AdminSeeder::class);
        $admin = $this->admin();
        $channels = app(NotificationChannelRepository::class);

        $secretUrl = 'https://discord.com/api/webhooks/123456789012345678/super-secret-webhook-token';
        $channelId = (string) Str::uuid7();

        $record = $channels->create(new NewNotificationChannel(
            id: $channelId,
            userId: (string) $admin->getKey(),
            type: ChannelType::DiscordWebhook,
            name: 'Private Alerts',
            plainSecret: $secretUrl,
            verifiedAt: new DateTimeImmutable('2026-12-16T01:00:00Z'),
        ));

        $this->assertTrue($record->hasSecret);
        $this->assertTrue($record->isVerified());
        $this->assertSame($secretUrl, $channels->decryptSecret($channelId));

        $rawColumn = DB::table('notification_channels')->where('id', $channelId)->value('encrypted_secret');
        $this->assertIsString($rawColumn);
        $this->assertNotSame($secretUrl, $rawColumn);
        $this->assertStringNotContainsString('super-secret-webhook-token', $rawColumn);
    }

    public function test_rules_filter_by_preset_and_source_health(): void
    {
        $this->seed(AdminSeeder::class);
        $admin = $this->admin();
        $userId = (string) $admin->getKey();
        $channels = app(NotificationChannelRepository::class);
        $rules = app(NotificationRuleRepository::class);

        $channel = $channels->create(new NewNotificationChannel(
            id: (string) Str::uuid7(),
            userId: $userId,
            type: ChannelType::DiscordDm,
            name: 'Admin DM',
            discordUserId: '123456789012345678',
            verifiedAt: new DateTimeImmutable('2026-12-16T01:00:00Z'),
        ));

        $presetId = (string) Str::uuid7();
        DB::table('role_presets')->insert([
            'id' => $presetId,
            'tenant_id' => $admin->tenant_id,
            'owner_user_id' => $userId,
            'name' => 'PHP/Laravel',
            'enabled' => true,
            'priority' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $matchRule = $rules->create(new NewNotificationRule(
            id: (string) Str::uuid7(),
            userId: $userId,
            rolePresetId: $presetId,
            channelId: $channel->id,
            eventTypes: [NotificationEventType::NewMatch, NotificationEventType::MaterialChange],
            minScore: 75,
            deliveryMode: DeliveryMode::Immediate,
            digestHour: 8,
            quietHoursEnabled: true,
            quietHoursStart: '22:00',
            quietHoursEnd: '07:00',
            quietHoursTimezone: 'Europe/Warsaw',
            maxImmediatePerHour: 5,
            maxImmediatePerDay: 20,
            materialChangeCooldownMinutes: 360,
        ));

        $healthRule = $rules->create(new NewNotificationRule(
            id: (string) Str::uuid7(),
            userId: $userId,
            rolePresetId: null,
            channelId: $channel->id,
            eventTypes: [NotificationEventType::SourceHealth],
            minScore: 0,
            deliveryMode: DeliveryMode::Immediate,
            digestHour: 8,
            quietHoursEnabled: false,
            quietHoursStart: '22:00',
            quietHoursEnd: '07:00',
            quietHoursTimezone: 'Europe/Warsaw',
            maxImmediatePerHour: 10,
            maxImmediatePerDay: 50,
            materialChangeCooldownMinutes: 0,
        ));

        $presetMatches = $rules->activeMatchRulesForPreset($userId, $presetId);
        $this->assertCount(1, $presetMatches);
        $this->assertSame($matchRule->id, $presetMatches[0]->id);

        $healthRules = $rules->activeSourceHealthRules();
        $this->assertCount(1, $healthRules);
        $this->assertSame($healthRule->id, $healthRules[0]->id);
    }

    public function test_outbox_enforces_idempotency_claims_atomically_and_sanitizes_attempts(): void
    {
        $this->seed(AdminSeeder::class);
        $admin = $this->admin();
        $userId = (string) $admin->getKey();
        $channels = app(NotificationChannelRepository::class);
        $outbox = app(NotificationOutboxRepository::class);

        $channel = $channels->create(new NewNotificationChannel(
            id: (string) Str::uuid7(),
            userId: $userId,
            type: ChannelType::DiscordWebhook,
            name: 'Fallback Webhook',
            plainSecret: 'https://discord.com/api/webhooks/111/secret',
            verifiedAt: new DateTimeImmutable('2026-12-16T01:00:00Z'),
        ));

        $first = $outbox->insertIfAbsent(new NewOutboxItem(
            id: (string) Str::uuid7(),
            userId: $userId,
            channelId: $channel->id,
            ruleId: null,
            clusterId: null,
            presetVersionId: null,
            sourceCode: null,
            eventType: NotificationEventType::Test,
            eventVersion: '1',
            idempotencyKey: 'u:test:key:1',
            status: OutboxStatus::Pending,
            payload: ['title' => 'Test Alert', 'bot_note' => 'Bearer abcdef1234567890'],
        ));

        $this->assertNotNull($first);
        $this->assertSame('Bearer [REDACTED]', $first->payload['bot_note']);

        $duplicate = $outbox->insertIfAbsent(new NewOutboxItem(
            id: (string) Str::uuid7(),
            userId: $userId,
            channelId: $channel->id,
            ruleId: null,
            clusterId: null,
            presetVersionId: null,
            sourceCode: null,
            eventType: NotificationEventType::Test,
            eventVersion: '1',
            idempotencyKey: 'u:test:key:1',
            status: OutboxStatus::Pending,
            payload: ['title' => 'Duplicate'],
        ));

        $this->assertNull($duplicate);

        $now = new DateTimeImmutable('2026-12-16T02:00:00Z');
        $claimed = $outbox->claimForSending($first->id, $now);
        $this->assertNotNull($claimed);
        $this->assertSame(OutboxStatus::Sending, $claimed->status);

        // Concurrent second claim fails because item is already SENDING.
        $this->assertNull($outbox->claimForSending($first->id, $now));

        $attempt = $outbox->recordAttempt(new NewDeliveryAttempt(
            id: (string) Str::uuid7(),
            outboxId: $first->id,
            attemptNumber: 1,
            startedAt: $now,
            finishedAt: $now,
            result: AttemptResult::RetryableFailure,
            httpStatus: 429,
            retryAfterSeconds: 45,
            errorCode: DeliveryErrorCode::RateLimited,
            sanitizedError: 'Rate limited via https://discord.com/api/webhooks/111/secret',
            responseMetadata: ['header' => 'Bot xyz987654321'],
        ));

        $this->assertStringNotContainsString('secret', (string) $attempt->sanitizedError);
        $this->assertSame('Bot [REDACTED]', $attempt->responseMetadata['header']);
    }
}

<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Modules\Notifications\Application\ChannelConfigurationInvalid;
use App\Modules\Notifications\Application\CreateNotificationChannel;
use App\Modules\Notifications\Application\CreateNotificationRule;
use App\Modules\Notifications\Application\DeleteNotificationChannel;
use App\Modules\Notifications\Application\DeleteNotificationRule;
use App\Modules\Notifications\Application\ResendDiscordVerification;
use App\Modules\Notifications\Application\SendTestNotification;
use App\Modules\Notifications\Application\UpdateNotificationChannel;
use App\Modules\Notifications\Application\UpdateNotificationRule;
use App\Modules\Notifications\Application\VerifyDiscordChannel;
use App\Modules\Notifications\Domain\ChannelType;
use App\Modules\Notifications\Domain\DeliveryErrorCode;
use App\Modules\Notifications\Domain\DeliveryMode;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Domain\OutboxStatus;
use App\Modules\Notifications\Infrastructure\Fake\FakeChannelDeliveryTransport;
use Carbon\CarbonImmutable;
use Database\Seeders\OwnerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class NotificationsManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_webhook_validation_and_creation(): void
    {
        $this->seed(OwnerSeeder::class);
        $userId = (string) User::query()->sole()->getKey();
        $createChannel = app(CreateNotificationChannel::class);

        $result = $createChannel(
            userId: $userId,
            type: ChannelType::DiscordWebhook,
            name: 'Job Radar Webhook',
            webhookUrl: 'https://discord.com/api/webhooks/123456789012345678/validTokenAbcdef12345',
        );

        $this->assertTrue($result->channel->isVerified());
        $this->assertTrue($result->channel->hasSecret);

        $this->expectException(ChannelConfigurationInvalid::class);
        $createChannel(
            userId: $userId,
            type: ChannelType::DiscordWebhook,
            name: 'Unsafe SSRF Webhook',
            webhookUrl: 'http://127.0.0.1/api/webhooks/123/abc',
        );
    }

    public function test_dm_verification_handles_wrong_expired_resend_and_valid_code(): void
    {
        $this->seed(OwnerSeeder::class);
        $userId = (string) User::query()->sole()->getKey();
        $fakeTransport = app(FakeChannelDeliveryTransport::class);

        CarbonImmutable::setTestNow('2026-12-16T10:00:00Z');
        $created = app(CreateNotificationChannel::class)(
            userId: $userId,
            type: ChannelType::DiscordDm,
            name: 'Personal DM',
            discordUserId: '123456789012345678',
        );

        $this->assertTrue($created->verificationDelivered);
        $this->assertFalse($created->channel->isVerified());
        $this->assertTrue($created->channel->hasPendingVerification);

        $delivered = $fakeTransport->deliveredForChannel($created->channel->id);
        $this->assertCount(1, $delivered);
        $codeLine = $delivered[0]->lines[1] ?? '';
        $this->assertSame(1, preg_match('/Verification code: ([A-Z0-9]{6})/', $codeLine, $matches));
        $firstCode = $matches[1] ?? '';
        $this->assertNotSame('', $firstCode);

        // Wrong code is rejected.
        try {
            app(VerifyDiscordChannel::class)($userId, $created->channel->id, 'WRONG1');
            $this->fail('Expected invalid code error.');
        } catch (ChannelConfigurationInvalid $exception) {
            $this->assertStringContainsString('does not match', $exception->getMessage());
        }

        // Expired code is rejected.
        CarbonImmutable::setTestNow('2026-12-16T10:20:00Z');
        try {
            app(VerifyDiscordChannel::class)($userId, $created->channel->id, $firstCode);
            $this->fail('Expected expired code error.');
        } catch (ChannelConfigurationInvalid $exception) {
            $this->assertStringContainsString('expired', $exception->getMessage());
        }

        // Resend and verify succeeds cleanly.
        $resent = app(ResendDiscordVerification::class)($userId, $created->channel->id);
        $this->assertTrue($resent->verificationDelivered);
        $deliveredAfter = $fakeTransport->deliveredForChannel($created->channel->id);
        $this->assertCount(2, $deliveredAfter);
        $this->assertSame(1, preg_match('/Verification code: ([A-Z0-9]{6})/', $deliveredAfter[1]->lines[1], $matches2));
        $secondCode = $matches2[1] ?? '';
        $this->assertNotSame('', $secondCode);

        $verified = app(VerifyDiscordChannel::class)($userId, $created->channel->id, strtolower($secondCode));
        $this->assertTrue($verified->isVerified());
        $this->assertFalse($verified->hasPendingVerification);
    }

    public function test_explicit_fallback_validation_and_channel_update_delete(): void
    {
        $this->seed(OwnerSeeder::class);
        $userId = (string) User::query()->sole()->getKey();
        $createChannel = app(CreateNotificationChannel::class);

        $webhook = $createChannel(
            userId: $userId,
            type: ChannelType::DiscordWebhook,
            name: 'Fallback Webhook',
            webhookUrl: 'https://discord.com/api/webhooks/123456789012345678/fallbackSecretToken12',
        )->channel;

        $dm = $createChannel(
            userId: $userId,
            type: ChannelType::DiscordDm,
            name: 'Primary DM',
            discordUserId: '123456789012345678',
        )->channel;

        $updated = app(UpdateNotificationChannel::class)(
            userId: $userId,
            channelId: $dm->id,
            name: 'Primary DM Updated',
            enabled: true,
            fallbackChannelId: $webhook->id,
        );

        $this->assertSame('Primary DM Updated', $updated->name);
        $this->assertSame($webhook->id, $updated->fallbackChannelId);

        // Disabling fallback webhook makes it invalid as a fallback target.
        app(UpdateNotificationChannel::class)(
            userId: $userId,
            channelId: $webhook->id,
            name: $webhook->name,
            enabled: false,
            fallbackChannelId: null,
        );

        $this->expectException(ChannelConfigurationInvalid::class);
        app(UpdateNotificationChannel::class)(
            userId: $userId,
            channelId: $dm->id,
            name: $updated->name,
            enabled: true,
            fallbackChannelId: $webhook->id,
        );
    }

    public function test_rule_crud_and_validation_and_test_notification_delivery(): void
    {
        $this->seed(OwnerSeeder::class);
        $owner = User::query()->sole();
        $userId = (string) $owner->getKey();

        $presetId = (string) Str::uuid7();
        DB::table('role_presets')->insert([
            'id' => $presetId,
            'tenant_id' => $owner->tenant_id,
            'owner_user_id' => $userId,
            'name' => 'PHP/Laravel',
            'enabled' => true,
            'priority' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $webhook = app(CreateNotificationChannel::class)(
            userId: $userId,
            type: ChannelType::DiscordWebhook,
            name: 'Verified Webhook',
            webhookUrl: 'https://discord.com/api/webhooks/123456789012345678/testWebhookToken98765',
        )->channel;

        $rule = app(CreateNotificationRule::class)(
            userId: $userId,
            channelId: $webhook->id,
            rolePresetId: $presetId,
            eventTypes: [NotificationEventType::NewMatch, NotificationEventType::MaterialChange],
            minScore: 75,
            deliveryMode: DeliveryMode::Immediate,
        );

        $updatedRule = app(UpdateNotificationRule::class)(
            userId: $userId,
            ruleId: $rule->id,
            channelId: $webhook->id,
            rolePresetId: $presetId,
            eventTypes: [NotificationEventType::NewMatch],
            minScore: 80,
            deliveryMode: DeliveryMode::DailyDigest,
            digestHour: 9,
            quietHoursEnabled: true,
            quietHoursStart: '22:00',
            quietHoursEnd: '07:00',
            quietHoursTimezone: 'Europe/Warsaw',
            maxImmediatePerHour: 3,
            maxImmediatePerDay: 10,
            materialChangeCooldownMinutes: 120,
            enabled: true,
        );

        $this->assertSame(80, $updatedRule->minScore);
        $this->assertSame(DeliveryMode::DailyDigest, $updatedRule->deliveryMode);

        // Test notification succeeds for verified webhook.
        $testOk = app(SendTestNotification::class)($userId, $webhook->id, 'https://sift.test/notifications');
        $this->assertTrue($testOk->delivered);
        $this->assertSame(OutboxStatus::Sent, $testOk->outbox->status);

        // Test notification fails permanently on unverified DM.
        $dm = app(CreateNotificationChannel::class)(
            userId: $userId,
            type: ChannelType::DiscordDm,
            name: 'Unverified DM',
            discordUserId: '123456789012345678',
        )->channel;

        $testFail = app(SendTestNotification::class)($userId, $dm->id, 'https://sift.test/notifications');
        $this->assertFalse($testFail->delivered);
        $this->assertSame(OutboxStatus::PermanentFailure, $testFail->outbox->status);
        $this->assertSame(DeliveryErrorCode::ChannelUnverified, $testFail->outbox->lastErrorCode);

        app(DeleteNotificationRule::class)($userId, $rule->id);
        app(DeleteNotificationChannel::class)($userId, $dm->id);
        $this->assertDatabaseMissing('notification_rules', ['id' => $rule->id]);
        $this->assertDatabaseMissing('notification_channels', ['id' => $dm->id]);
    }
}

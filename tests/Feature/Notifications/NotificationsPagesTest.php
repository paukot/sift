<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Notifications\Application\Contracts\NotificationOutboxRepository;
use App\Modules\Notifications\Application\Data\NewOutboxItem;
use App\Modules\Notifications\Domain\DeliveryErrorCode;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Domain\OutboxStatus;
use App\Modules\Notifications\Infrastructure\Fake\FakeChannelDeliveryTransport;
use App\Modules\Notifications\Infrastructure\Models\NotificationChannelModel;
use App\Modules\Notifications\Infrastructure\Models\NotificationRuleModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class NotificationsPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        config(['sift.admin.email' => 'admin@sift.test']);
        $this->admin = User::factory()->admin()->create(['email' => 'admin@sift.test']);
    }

    public function test_guests_are_blocked_and_a_member_starts_with_nothing(): void
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
        $this->post(route('notifications.channels.store'), [])->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create(['email' => 'member@sift.test']));

        $this->get(route('notifications.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('channels', 0)
            ->has('rules', 0)
        );
    }

    public function test_notifications_page_never_exposes_secrets_and_supports_channel_rule_and_retry_flows(): void
    {
        $this->actingAs($this->admin);
        config()->set('sift.discord.bot_token', 'SUPER_SECRET_BOT_TOKEN_NEVER_LEAK');

        $presetVersion = app(CreatePreset::class)($this->admin->tenant_id, $this->admin->id, [
            'name' => 'PHP/Laravel',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php']],
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ]);
        app(ActivatePresetVersion::class)($presetVersion->presetId, $presetVersion->id);

        $secretWebhook = 'https://discord.com/api/webhooks/123456789012345678/SECRET_WEBHOOK_TOKEN_NEVER_LEAK';

        // 1. Create verified webhook channel.
        $this->post(route('notifications.channels.store'), [
            'type' => 'discord_webhook',
            'name' => 'Private Webhook',
            'webhook_url' => $secretWebhook,
        ])->assertRedirect(route('notifications.index'));

        $webhookModel = NotificationChannelModel::query()->where('name', 'Private Webhook')->firstOrFail();

        // 2. Create Discord DM channel with explicit fallback, verify it, and test delivery.
        $this->post(route('notifications.channels.store'), [
            'type' => 'discord_dm',
            'name' => 'Admin DM',
            'discord_user_id' => '123456789012345678',
            'fallback_channel_id' => $webhookModel->id,
        ])->assertRedirect(route('notifications.index'));

        $dmModel = NotificationChannelModel::query()->where('name', 'Admin DM')->firstOrFail();
        $deliveredVerification = app(FakeChannelDeliveryTransport::class)->deliveredForChannel($dmModel->id);
        $this->assertCount(1, $deliveredVerification);
        $this->assertSame(1, preg_match('/Verification code: ([A-Z0-9]{6})/', $deliveredVerification[0]->lines[1] ?? '', $matches));
        $code = $matches[1] ?? '';
        $this->assertNotSame('', $code);

        $this->post(route('notifications.channels.verify', $dmModel->id), ['code' => $code])
            ->assertRedirect(route('notifications.index'));

        $this->post(route('notifications.channels.test', $webhookModel->id))
            ->assertRedirect(route('notifications.index'))
            ->assertSessionHas('success');

        // 3. Create & update a notification rule.
        $this->post(route('notifications.rules.store'), [
            'channel_id' => $dmModel->id,
            'role_preset_id' => $presetVersion->presetId,
            'event_types' => ['new_match', 'material_change'],
            'min_score' => 75,
            'delivery_mode' => 'immediate',
            'digest_hour' => 8,
            'quiet_hours_enabled' => true,
            'quiet_hours_start' => '22:00',
            'quiet_hours_end' => '07:00',
            'quiet_hours_timezone' => 'Europe/Warsaw',
            'max_immediate_per_hour' => 5,
            'max_immediate_per_day' => 20,
            'material_change_cooldown_minutes' => 360,
        ])->assertRedirect(route('notifications.index'));

        $ruleModel = NotificationRuleModel::query()->firstOrFail();

        // 4. Create a permanently failed outbox item and retry it from UI endpoint.
        $outboxRepo = app(NotificationOutboxRepository::class);
        $failedItem = $outboxRepo->insertIfAbsent(new NewOutboxItem(
            id: (string) Str::uuid7(),
            userId: $this->admin->id,
            channelId: $webhookModel->id,
            ruleId: $ruleModel->id,
            clusterId: null,
            presetVersionId: null,
            sourceCode: null,
            eventType: NotificationEventType::Test,
            eventVersion: '1',
            idempotencyKey: 'u:page-test:retry:1',
            status: OutboxStatus::Pending,
            payload: [
                'channel_name' => 'Private Webhook',
                'sent_at_iso' => '2026-12-16T02:00:00Z',
                'app_notifications_url' => 'https://sift.test/notifications',
            ],
        ));
        $this->assertNotNull($failedItem);
        $outboxRepo->markPermanentFailure($failedItem->id, 1, DeliveryErrorCode::ServerError, 'Temporary outage');

        // Render page and assert Inertia props and absence of secrets.
        $response = $this->get(route('notifications.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Notifications/Index')
                ->where('fakeMode', true)
                ->has('channels', 2)
                ->has('rules', 1)
                ->has('presets', 1)
                ->has('outbox', 2)
            );

        $serialized = json_encode($response->inertiaProps(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('SECRET_WEBHOOK_TOKEN_NEVER_LEAK', $serialized);
        $this->assertStringNotContainsString('SUPER_SECRET_BOT_TOKEN_NEVER_LEAK', $serialized);
        $this->assertStringNotContainsString('encrypted_secret', $serialized);

        $this->post(route('notifications.outbox.retry', $failedItem->id))
            ->assertRedirect(route('notifications.index'))
            ->assertSessionHas('success');
        $this->assertSame(OutboxStatus::Sent, $outboxRepo->find($failedItem->id)?->status);

        // Clean deletes.
        $this->delete(route('notifications.rules.destroy', $ruleModel->id))
            ->assertRedirect(route('notifications.index'));
        $this->delete(route('notifications.channels.destroy', $dmModel->id))
            ->assertRedirect(route('notifications.index'));
    }

    public function test_notifications_page_exposes_bot_invite_links_when_application_id_is_configured(): void
    {
        $this->actingAs($this->admin);
        config()->set('sift.discord.application_id', null);

        $this->get(route('notifications.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Notifications/Index')
                ->where('botInvite', null)
            );

        config()->set('sift.discord.application_id', '123456789012345678');

        foreach ([$this->admin, User::factory()->create(['email' => 'member2@sift.test'])] as $viewer) {
            $this->actingAs($viewer)
                ->get(route('notifications.index'))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->component('Notifications/Index')
                    ->where('botInvite.applicationId', '123456789012345678')
                    ->where('botInvite.installUrl', 'https://discord.com/oauth2/authorize?client_id=123456789012345678')
                    ->where('botInvite.serverUrl', 'https://discord.com/oauth2/authorize?client_id=123456789012345678&permissions=0&scope=bot')
                );
        }
    }
}

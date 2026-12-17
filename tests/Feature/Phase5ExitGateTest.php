<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Deduplication\Application\Contracts\ClusterDirectory;
use App\Modules\Deduplication\Application\MergeClusters;
use App\Modules\Deduplication\Domain\MergeOrigin;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Matching\Application\EvaluateSnapshots;
use App\Modules\Matching\Application\ProjectFeed;
use App\Modules\Notifications\Application\Contracts\MatchNotificationEnqueuer;
use App\Modules\Notifications\Application\CreateNotificationChannel;
use App\Modules\Notifications\Application\CreateNotificationRule;
use App\Modules\Notifications\Application\Data\MatchNotificationTrigger;
use App\Modules\Notifications\Application\VerifyDiscordChannel;
use App\Modules\Notifications\Domain\ChannelType;
use App\Modules\Notifications\Domain\DeliveryErrorCode;
use App\Modules\Notifications\Domain\DeliveryMode;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Domain\OutboxStatus;
use App\Modules\Notifications\Infrastructure\Models\NotificationDeliveryAttemptModel;
use App\Modules\Notifications\Infrastructure\Models\NotificationOutboxModel;
use App\Modules\Sources\Application\RecordSourceRunOutcome;
use App\Modules\Sources\Domain\RunOutcomeSignal;
use App\Modules\Workflow\Application\AddJobNote;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\Support\CrossSourceFixtures;
use Tests\Support\OperatesSources;
use Tests\TestCase;

/**
 * Phase 5 exit gate (docs/10 section 8 & docs/12 section 6):
 * - A qualifying cluster creates at most one outbox item per idempotency key;
 *   re-ingesting unchanged data never resends it.
 * - Multi-source clusters emit one alert carrying all active source links and zero private notes.
 * - Quiet hours defer immediate alerts until the window closes; rate limits & cooldowns apply.
 * - Transient Discord failures retry with Retry-After backoff; permanent 50007 DM failures
 *   surface visibly in UI, never silently reroute, and deliver to explicit webhook fallback when set.
 * - Bot tokens, webhook URLs, and private notes never appear in Discord payloads, attempts, or UI props.
 * - Test delivery verifies channels; circuit-breaker opening sends separate source_health alerts.
 */
final class Phase5ExitGateTest extends TestCase
{
    use OperatesSources;
    use RefreshDatabase;

    private const BOT_TOKEN = 'PHASE5_EXIT_BOT_TOKEN_SECRET';

    private const WEBHOOK_URL = 'https://discord.com/api/webhooks/123456789012345678/PHASE5_EXIT_WEBHOOK_SECRET';

    private User $admin;

    private string $presetId;

    private string $presetVersionId;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        CarbonImmutable::setTestNow('2026-12-16T12:00:00Z');
        config([
            'sift.admin.email' => 'admin@sift.test',
            'sift.fakes.discord' => false,
            'sift.discord.bot_token' => self::BOT_TOKEN,
            'sift.discord.api_base' => 'https://discord.com/api/v10',
        ]);

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->seedSources();
        $this->admin = User::factory()->admin()->create(['email' => 'admin@sift.test']);
        $this->actingAs($this->admin);

        $created = app(CreatePreset::class)($this->admin->tenant_id, $this->admin->id, [
            'name' => 'PHP/Laravel',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php'], 'preferred' => ['laravel']],
            'workModes' => ['remote', 'hybrid'],
            'eligibilityThreshold' => 50,
            'notificationThreshold' => 60,
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ]);
        app(ActivatePresetVersion::class)($created->presetId, $created->id);
        $this->presetId = $created->presetId;
        $this->presetVersionId = $created->id;
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_phase_5_exit_gate_over_real_discord_http_contracts(): void
    {
        $sentDmBodies = [];
        $sentWebhookBodies = [];
        $dmAttempt = 0;

        Http::fake(function (Request $request) use (&$sentDmBodies, &$sentWebhookBodies, &$dmAttempt) {
            $url = $request->url();

            if ($url === 'https://discord.com/api/v10/users/@me/channels') {
                return Http::response(['id' => 'dm-exit-1'], 200);
            }

            if ($url === 'https://discord.com/api/v10/channels/dm-exit-1/messages') {
                $dmAttempt++;
                $data = $request->data();
                $sentDmBodies[] = (string) ($data['content'] ?? '');

                // Attempt 1: verification code succeeds.
                if ($dmAttempt === 1) {
                    return Http::response(['id' => 'dm-verify-1'], 200);
                }

                // Attempt 2: rate-limited (429 Retry-After: 35).
                if ($dmAttempt === 2) {
                    return Http::response(['message' => 'Rate limited', 'retry_after' => 35], 429, ['Retry-After' => '35']);
                }

                // Attempt 3+: permanent DM-disabled rejection (50007).
                return Http::response(['code' => 50007, 'message' => 'Cannot send messages to this user'], 403);
            }

            if (str_starts_with($url, self::WEBHOOK_URL)) {
                $sentWebhookBodies[] = (string) json_encode($request->data(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

                return Http::response(['id' => 'wh-exit-'.count($sentWebhookBodies)], 200);
            }

            return Http::response(['message' => 'Unexpected request'], 500);
        });

        // 1. Link webhook (for test + explicit fallback) and verify DM channel via HTTP.
        $webhook = app(CreateNotificationChannel::class)(
            userId: $this->admin->id,
            type: ChannelType::DiscordWebhook,
            name: 'Fallback Webhook',
            webhookUrl: self::WEBHOOK_URL,
        )->channel;

        $dm = app(CreateNotificationChannel::class)(
            userId: $this->admin->id,
            type: ChannelType::DiscordDm,
            name: 'Admin DM',
            discordUserId: '555666777888999000',
        )->channel;

        $this->assertCount(1, $sentDmBodies);
        $this->assertSame(1, preg_match('/Verification code: ([A-Z0-9]{6})/', $sentDmBodies[0], $matches));
        $dm = app(VerifyDiscordChannel::class)($this->admin->id, $dm->id, $matches[1] ?? '');
        $this->assertTrue($dm->isVerified());

        // 2. Test-delivery action on UI verifies webhook channel.
        $this->post(route('notifications.channels.test', $webhook->id))
            ->assertRedirect(route('notifications.index'))
            ->assertSessionHas('success');
        $this->assertCount(1, $sentWebhookBodies);
        $this->assertStringContainsString('[Sift Test]', $sentWebhookBodies[0]);

        // 3. Ingest multi-source fixture, merge two listings into one vacancy cluster, attach private note.
        $recorded = CrossSourceFixtures::recordFixture('vacancy-php-senior.json');
        $clusterA = app(ClusterDirectory::class)->clusterIdOfListing($recorded[0]['listingId']);
        $clusterB = app(ClusterDirectory::class)->clusterIdOfListing($recorded[1]['listingId']);
        $this->assertNotNull($clusterA);
        $this->assertNotNull($clusterB);

        app(AddJobNote::class)($this->admin->id, $clusterA, 'ADMIN_PRIVATE_NOTE_NEVER_SEND');
        app(MergeClusters::class)(
            survivorClusterId: $clusterA,
            absorbedClusterId: $clusterB,
            origin: MergeOrigin::Manual,
            reason: 'Merged before notifications',
            userId: $this->admin->id,
            score: 80,
        );

        // 4. Configure immediate DM rule and source_health rule.
        app(CreateNotificationRule::class)(
            userId: $this->admin->id,
            channelId: $dm->id,
            rolePresetId: $this->presetId,
            eventTypes: [NotificationEventType::NewMatch, NotificationEventType::MaterialChange],
            minScore: 50,
            deliveryMode: DeliveryMode::Immediate,
            quietHoursEnabled: true,
            quietHoursStart: '22:00',
            quietHoursEnd: '07:00',
            quietHoursTimezone: 'Europe/Warsaw',
            maxImmediatePerHour: 2,
            maxImmediatePerDay: 5,
            materialChangeCooldownMinutes: 120,
        );

        app(CreateNotificationRule::class)(
            userId: $this->admin->id,
            channelId: $webhook->id,
            rolePresetId: null,
            eventTypes: [NotificationEventType::SourceHealth],
            minScore: 0,
            deliveryMode: DeliveryMode::Immediate,
            quietHoursEnabled: false,
        );

        // Project cluster -> enqueues DM outbox item -> attempt #2 hits 429 Retry-After 35s.
        app(ProjectFeed::class)->forCluster($clusterA);
        // Re-evaluation/re-projection must never create a duplicate outbox row.
        app(ProjectFeed::class)->forCluster($clusterA);
        app(EvaluateSnapshots::class)([$recorded[0]['snapshotId'], $recorded[1]['snapshotId']], $this->presetVersionId, now()->toDateTimeImmutable());

        $dmOutboxRows = NotificationOutboxModel::query()
            ->where('channel_id', $dm->id)
            ->where('cluster_id', $clusterA)
            ->get();
        $this->assertCount(1, $dmOutboxRows);
        $dmOutbox = $dmOutboxRows[0];
        $this->assertSame(OutboxStatus::RetryableFailure->value, $dmOutbox->status);
        $this->assertSame('2026-12-16T12:00:35+00:00', $dmOutbox->not_before?->toDateTimeImmutable()->format('c'));

        // Retry after Retry-After -> attempt #3 hits 50007 DmForbidden -> permanent failure, NO silent fallback!
        CarbonImmutable::setTestNow('2026-12-16T12:00:40Z');
        Artisan::call('notifications:dispatch');
        $dmOutbox->refresh();
        $this->assertSame(OutboxStatus::PermanentFailure->value, $dmOutbox->status);
        $this->assertSame(DeliveryErrorCode::DmForbidden->value, $dmOutbox->last_error_code);
        $this->assertCount(1, $sentWebhookBodies, 'No silent webhook fallback when fallback_channel_id is unset.');

        // Configure explicit fallback via UI PATCH and retry from UI POST.
        $this->patch(route('notifications.channels.update', $dm->id), [
            'name' => 'Admin DM',
            'enabled' => true,
            'fallback_channel_id' => $webhook->id,
        ])->assertRedirect(route('notifications.index'));

        $this->post(route('notifications.outbox.retry', $dmOutbox->id))
            ->assertRedirect(route('notifications.index'));

        // Explicit fallback delivered ONE multi-source message with both board links and zero private notes!
        $this->assertCount(2, $sentWebhookBodies);
        $deliveredAlert = $sentWebhookBodies[1];
        $this->assertStringContainsString('justjoin.it', $deliveredAlert);
        $this->assertStringContainsString('nofluffjobs.com', $deliveredAlert);
        $this->assertStringNotContainsString('ADMIN_PRIVATE_NOTE_NEVER_SEND', $deliveredAlert);

        // 5. Rate limit and material-change cooldown on an active healthy webhook rule.
        $webhookMatchRule = app(CreateNotificationRule::class)(
            userId: $this->admin->id,
            channelId: $webhook->id,
            rolePresetId: $this->presetId,
            eventTypes: [NotificationEventType::NewMatch, NotificationEventType::MaterialChange],
            minScore: 50,
            deliveryMode: DeliveryMode::Immediate,
            maxImmediatePerHour: 2,
            maxImmediatePerDay: 5,
            materialChangeCooldownMinutes: 120,
        );
        $enqueuer = app(MatchNotificationEnqueuer::class);
        $enqueuer->enqueueForMatch(new MatchNotificationTrigger(
            userId: $this->admin->id,
            clusterId: $clusterA,
            presetId: $this->presetId,
            presetVersionId: $this->presetVersionId,
            presetName: 'PHP/Laravel',
            score: 88,
            reasons: ['Salary updated'],
            hasMaterialChange: true,
            changeEventVersion: 'mc-exit-1',
        ));
        $enqueuer->enqueueForMatch(new MatchNotificationTrigger(
            userId: $this->admin->id,
            clusterId: $clusterA,
            presetId: $this->presetId,
            presetVersionId: $this->presetVersionId,
            presetName: 'PHP/Laravel',
            score: 89,
            reasons: ['Title updated'],
            hasMaterialChange: true,
            changeEventVersion: 'mc-exit-2',
        ));
        $this->assertDatabaseHas('notification_outbox', [
            'rule_id' => $webhookMatchRule->id,
            'status' => OutboxStatus::SuppressedCooldown->value,
        ]);

        // 6. Quiet hours (23:00 Europe/Warsaw) defers immediate alerts cleanly.
        CarbonImmutable::setTestNow('2026-12-16T22:00:00Z');
        $clusterC = app(ClusterDirectory::class)->clusterIdOfListing($recorded[2]['listingId']);
        $this->assertNotNull($clusterC);
        app(ProjectFeed::class)->forCluster($clusterC);
        $this->assertDatabaseHas('notification_outbox', [
            'cluster_id' => $clusterC,
            'status' => OutboxStatus::DeferredQuietHours->value,
        ]);

        // 7. Sustained source circuit breaker opening sends separate source_health alert.
        app(RecordSourceRunOutcome::class)('just_join_it', new RunOutcomeSignal(
            accessBlocked: true,
            failed: false,
            succeeded: false,
            cancelled: false,
        ));
        $this->assertDatabaseHas('notification_outbox', [
            'source_code' => 'just_join_it',
            'event_type' => NotificationEventType::SourceHealth->value,
            'status' => OutboxStatus::Sent->value,
        ]);

        // 8. Verify Notifications UI displays permanent failure visibly and leaks zero secrets or notes.
        $pageResponse = $this->get(route('notifications.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Notifications/Index')
                ->where('fakeMode', false)
            );

        $serializedUi = json_encode($pageResponse->inertiaProps(), JSON_THROW_ON_ERROR);
        $serializedAttempts = json_encode(NotificationDeliveryAttemptModel::query()->get()->toArray(), JSON_THROW_ON_ERROR);
        $serializedOutbox = json_encode(NotificationOutboxModel::query()->get()->toArray(), JSON_THROW_ON_ERROR);

        foreach ([$serializedUi, $serializedAttempts, $serializedOutbox] as $blob) {
            $this->assertStringNotContainsString(self::BOT_TOKEN, $blob);
            $this->assertStringNotContainsString(self::WEBHOOK_URL, $blob);
            $this->assertStringNotContainsString('PHASE5_EXIT_WEBHOOK_SECRET', $blob);
            $this->assertStringNotContainsString('ADMIN_PRIVATE_NOTE_NEVER_SEND', $blob);
        }
    }
}

<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Modules\Deduplication\Application\Contracts\ClusterDirectory;
use App\Modules\Deduplication\Application\MergeClusters;
use App\Modules\Deduplication\Domain\MergeOrigin;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Matching\Application\EvaluateSnapshots;
use App\Modules\Matching\Application\ProjectFeed;
use App\Modules\Notifications\Application\Contracts\MatchNotificationEnqueuer;
use App\Modules\Notifications\Application\Contracts\NotificationChannelRepository;
use App\Modules\Notifications\Application\Contracts\NotificationOutboxRepository;
use App\Modules\Notifications\Application\CreateNotificationChannel;
use App\Modules\Notifications\Application\CreateNotificationRule;
use App\Modules\Notifications\Application\Data\MatchNotificationTrigger;
use App\Modules\Notifications\Application\DeliverOutboxItem;
use App\Modules\Notifications\Application\UpdateNotificationChannel;
use App\Modules\Notifications\Application\VerifyDiscordChannel;
use App\Modules\Notifications\Domain\ChannelType;
use App\Modules\Notifications\Domain\DeliveryErrorCode;
use App\Modules\Notifications\Domain\DeliveryMode;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Domain\OutboxStatus;
use App\Modules\Notifications\Infrastructure\Fake\FakeChannelDeliveryTransport;
use App\Modules\Notifications\Infrastructure\Models\NotificationOutboxModel;
use App\Modules\Sources\Application\RecordSourceRunOutcome;
use App\Modules\Sources\Domain\RunOutcomeSignal;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Workflow\Application\AddJobNote;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\Support\CrossSourceFixtures;
use Tests\Support\OperatesSources;
use Tests\TestCase;

final class NotificationPipelineTest extends TestCase
{
    use OperatesSources;
    use RefreshDatabase;

    private User $admin;

    private string $presetId;

    private string $presetVersionId;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        CarbonImmutable::setTestNow('2026-12-16T12:00:00Z');
        config(['sift.admin.email' => 'admin@sift.test']);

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

    public function test_multi_source_cluster_enqueues_once_with_all_links_and_re_evaluation_never_resends(): void
    {
        $recorded = CrossSourceFixtures::recordFixture('vacancy-php-senior.json');
        $first = $recorded[0];
        $second = $recorded[1];

        $clusterA = app(ClusterDirectory::class)->clusterIdOfListing($first['listingId']);
        $clusterB = app(ClusterDirectory::class)->clusterIdOfListing($second['listingId']);
        $this->assertNotNull($clusterA);
        $this->assertNotNull($clusterB);

        // Merge second source listing into first cluster and attach a private note before alerts fire.
        app(AddJobNote::class)($this->admin->id, $clusterA, 'Private admin note that must never reach Discord');
        app(MergeClusters::class)(
            survivorClusterId: $clusterA,
            absorbedClusterId: $clusterB,
            origin: MergeOrigin::Manual,
            reason: 'Confirmed cross-source vacancy duplicate',
            userId: $this->admin->id,
            score: 80,
            evidence: ['test' => true],
        );

        $webhook = $this->createVerifiedWebhook('Alerts Webhook');
        app(CreateNotificationRule::class)(
            userId: $this->admin->id,
            channelId: $webhook,
            rolePresetId: $this->presetId,
            eventTypes: [NotificationEventType::NewMatch, NotificationEventType::MaterialChange],
            minScore: 50,
            deliveryMode: DeliveryMode::Immediate,
        );

        // Project feed and re-evaluate both snapshots: must enqueue at most ONE outbox entry for the cluster.
        app(ProjectFeed::class)->forCluster($clusterA);
        app(EvaluateSnapshots::class)([$first['snapshotId'], $second['snapshotId']], $this->presetVersionId, now()->toDateTimeImmutable());

        $outboxRows = NotificationOutboxModel::query()->where('channel_id', $webhook)->get();
        $this->assertCount(1, $outboxRows);
        $this->assertSame(OutboxStatus::Sent->value, $outboxRows[0]->status);

        $delivered = app(FakeChannelDeliveryTransport::class)->deliveredForChannel($webhook);
        $this->assertCount(1, $delivered);
        $body = $delivered[0]->title."\n".implode("\n", $delivered[0]->lines);

        $this->assertStringContainsString('justjoin.it', $body);
        $this->assertStringContainsString('nofluffjobs.com', $body);
        $this->assertStringNotContainsString('Private admin note', $body);
    }

    public function test_quiet_hours_defers_alerts_and_dispatch_command_releases_when_window_ends(): void
    {
        CarbonImmutable::setTestNow('2026-12-16T21:30:00Z'); // 22:30 Europe/Warsaw (quiet).
        $webhook = $this->createVerifiedWebhook('Quiet Webhook');
        app(CreateNotificationRule::class)(
            userId: $this->admin->id,
            channelId: $webhook,
            rolePresetId: $this->presetId,
            eventTypes: [NotificationEventType::NewMatch],
            minScore: 50,
            deliveryMode: DeliveryMode::Immediate,
            quietHoursEnabled: true,
            quietHoursStart: '22:00',
            quietHoursEnd: '07:00',
            quietHoursTimezone: 'Europe/Warsaw',
        );

        CrossSourceFixtures::recordFixture('vacancy-php-senior.json');

        $outboxRows = NotificationOutboxModel::query()->where('channel_id', $webhook)->get();
        $this->assertCount(3, $outboxRows);
        foreach ($outboxRows as $row) {
            $this->assertSame(OutboxStatus::DeferredQuietHours->value, $row->status);
            $this->assertSame('2026-12-17T06:00:00+00:00', $row->not_before?->toDateTimeImmutable()->format('c'));
        }
        $this->assertCount(0, app(FakeChannelDeliveryTransport::class)->deliveredForChannel($webhook));

        // Still quiet at 05:59 UTC -> dispatch command skips it.
        CarbonImmutable::setTestNow('2026-12-17T05:59:00Z');
        Artisan::call('notifications:dispatch');
        $this->assertSame(OutboxStatus::DeferredQuietHours->value, $outboxRows[0]->fresh()?->status);

        // Window ends at 06:00 UTC -> dispatch command delivers all 3.
        CarbonImmutable::setTestNow('2026-12-17T06:01:00Z');
        Artisan::call('notifications:dispatch');
        foreach ($outboxRows as $row) {
            $this->assertSame(OutboxStatus::Sent->value, $row->fresh()?->status);
        }
        $this->assertCount(3, app(FakeChannelDeliveryTransport::class)->deliveredForChannel($webhook));
    }

    public function test_transient_retry_backoff_and_permanent_dm_failure_explicit_fallback(): void
    {
        $transport = app(FakeChannelDeliveryTransport::class);

        $dm = $this->createVerifiedDm('Admin DM');
        $fallbackWebhook = $this->createVerifiedWebhook('Private Server Webhook');

        // Configure retryable rate limit on DM for all 3 initial deliveries.
        for ($i = 0; $i < 3; $i++) {
            $transport->failNextForChannel($dm, DeliveryErrorCode::RateLimited, retryable: true, retryAfterSeconds: 45, message: 'Rate limited');
        }

        app(CreateNotificationRule::class)(
            userId: $this->admin->id,
            channelId: $dm,
            rolePresetId: $this->presetId,
            eventTypes: [NotificationEventType::NewMatch],
            minScore: 50,
            deliveryMode: DeliveryMode::Immediate,
        );

        // Without fallback configured, DM retries on backoff, then permanently fails without silently rerouting.
        CrossSourceFixtures::recordFixture('vacancy-php-senior.json');
        $dmOutbox = NotificationOutboxModel::query()->where('channel_id', $dm)->orderBy('id')->first();
        $this->assertNotNull($dmOutbox);
        $this->assertSame(OutboxStatus::RetryableFailure->value, $dmOutbox->status);
        $this->assertSame('2026-12-16T12:00:45+00:00', $dmOutbox->not_before?->toDateTimeImmutable()->format('c'));

        // Next sends hit permanent DmForbidden (50007).
        for ($i = 0; $i < 3; $i++) {
            $transport->failNextForChannel($dm, DeliveryErrorCode::DmForbidden, retryable: false, message: 'Recipient blocks DMs (50007)');
        }
        CarbonImmutable::setTestNow('2026-12-16T12:01:00Z');
        Artisan::call('notifications:dispatch');

        $dmOutbox->refresh();
        $this->assertSame(OutboxStatus::PermanentFailure->value, $dmOutbox->status);
        $this->assertSame(DeliveryErrorCode::DmForbidden->value, $dmOutbox->last_error_code);
        $this->assertCount(0, NotificationOutboxModel::query()->where('channel_id', $fallbackWebhook)->get());

        $dmChannel = app(NotificationChannelRepository::class)->find($dm);
        $this->assertSame(DeliveryErrorCode::DmForbidden, $dmChannel?->lastErrorCode);

        // Now explicitly configure fallback webhook and replay the failed DM item.
        app(UpdateNotificationChannel::class)(
            userId: $this->admin->id,
            channelId: $dm,
            name: 'Admin DM',
            enabled: true,
            fallbackChannelId: $fallbackWebhook,
        );
        $transport->failNextForChannel($dm, DeliveryErrorCode::DmForbidden, retryable: false, message: 'Recipient blocks DMs (50007)');

        app(NotificationOutboxRepository::class)->resetForRetry($this->admin->id, $dmOutbox->id);
        app(DeliverOutboxItem::class)->deliver($dmOutbox->id);

        $fallbackRows = NotificationOutboxModel::query()->where('channel_id', $fallbackWebhook)->get();
        $this->assertCount(1, $fallbackRows);
        $this->assertSame(OutboxStatus::Sent->value, $fallbackRows[0]->status);
        $this->assertStringContainsString(':fb:'.$fallbackWebhook, $fallbackRows[0]->idempotency_key);
        $this->assertCount(1, $transport->deliveredForChannel($fallbackWebhook));
    }

    public function test_rate_limit_and_material_change_cooldown_are_honored(): void
    {
        $webhook = $this->createVerifiedWebhook('Rate Limited Webhook');
        $rule = app(CreateNotificationRule::class)(
            userId: $this->admin->id,
            channelId: $webhook,
            rolePresetId: $this->presetId,
            eventTypes: [NotificationEventType::NewMatch, NotificationEventType::MaterialChange],
            minScore: 50,
            deliveryMode: DeliveryMode::Immediate,
            maxImmediatePerHour: 1,
            maxImmediatePerDay: 5,
            materialChangeCooldownMinutes: 120,
        );

        CrossSourceFixtures::recordFixture('vacancy-php-senior.json');
        $allOutbox = NotificationOutboxModel::query()->where('channel_id', $webhook)->get();
        $this->assertCount(3, $allOutbox);

        $sentNow = $allOutbox->where('status', OutboxStatus::Sent->value);
        $deferred = $allOutbox->where('status', OutboxStatus::Pending->value);
        $this->assertCount(1, $sentNow);
        $this->assertCount(2, $deferred);

        // First material change creates a MaterialChange entry; a second within 120 minutes hits SUPPRESSED_COOLDOWN.
        $sentClusterId = (string) $sentNow->first()?->cluster_id;
        $enqueuer = app(MatchNotificationEnqueuer::class);

        $enqueuer->enqueueForMatch(new MatchNotificationTrigger(
            userId: $this->admin->id,
            clusterId: $sentClusterId,
            presetId: $this->presetId,
            presetVersionId: $this->presetVersionId,
            presetName: 'PHP/Laravel',
            score: 90,
            reasons: ['Salary updated'],
            hasMaterialChange: true,
            changeEventVersion: 'mc-test-1',
        ));

        $enqueuer->enqueueForMatch(new MatchNotificationTrigger(
            userId: $this->admin->id,
            clusterId: $sentClusterId,
            presetId: $this->presetId,
            presetVersionId: $this->presetVersionId,
            presetName: 'PHP/Laravel',
            score: 91,
            reasons: ['Title updated'],
            hasMaterialChange: true,
            changeEventVersion: 'mc-test-2',
        ));

        $suppressed = NotificationOutboxModel::query()
            ->where('channel_id', $webhook)
            ->where('rule_id', $rule->id)
            ->where('status', OutboxStatus::SuppressedCooldown->value)
            ->first();

        $this->assertNotNull($suppressed);
    }

    public function test_daily_digest_and_source_health_circuit_open_notifications(): void
    {
        CarbonImmutable::setTestNow('2026-12-16T07:00:00Z'); // 08:00 Europe/Warsaw.
        $webhook = $this->createVerifiedWebhook('Digest & Ops Webhook');

        app(CreateNotificationRule::class)(
            userId: $this->admin->id,
            channelId: $webhook,
            rolePresetId: $this->presetId,
            eventTypes: [NotificationEventType::DailyDigest],
            minScore: 50,
            deliveryMode: DeliveryMode::DailyDigest,
            digestHour: 8,
            quietHoursTimezone: 'Europe/Warsaw',
        );

        app(CreateNotificationRule::class)(
            userId: $this->admin->id,
            channelId: $webhook,
            rolePresetId: null,
            eventTypes: [NotificationEventType::SourceHealth],
            minScore: 0,
            deliveryMode: DeliveryMode::Immediate,
            quietHoursEnabled: false,
        );

        CrossSourceFixtures::recordFixture('vacancy-php-senior.json');

        // Immediate ingestion did NOT send an immediate match alert for the DailyDigest rule.
        $this->assertCount(0, NotificationOutboxModel::query()->where('channel_id', $webhook)->get());

        Artisan::call('notifications:digest');

        $digestRow = NotificationOutboxModel::query()
            ->where('channel_id', $webhook)
            ->where('event_type', NotificationEventType::DailyDigest->value)
            ->first();
        $this->assertNotNull($digestRow);
        $this->assertSame(OutboxStatus::Sent->value, $digestRow->status);

        // Trigger sustained source circuit breaker opening.
        $recorder = app(RecordSourceRunOutcome::class);
        $recorder('just_join_it', new RunOutcomeSignal(
            accessBlocked: true,
            failed: false,
            succeeded: false,
            cancelled: false,
        ));

        $healthRow = NotificationOutboxModel::query()
            ->where('channel_id', $webhook)
            ->where('event_type', NotificationEventType::SourceHealth->value)
            ->first();

        $this->assertNotNull($healthRow);
        $this->assertSame('just_join_it', $healthRow->source_code);
        $this->assertSame(OutboxStatus::Sent->value, $healthRow->status);
    }

    public function test_a_source_alerts_once_when_its_failures_are_sustained_and_once_when_it_recovers(): void
    {
        CarbonImmutable::setTestNow('2026-12-16T07:00:00Z');
        $webhook = $this->createVerifiedWebhook('Ops Webhook');
        app(CreateNotificationRule::class)(
            userId: $this->admin->id,
            channelId: $webhook,
            rolePresetId: null,
            eventTypes: [NotificationEventType::SourceHealth],
            minScore: 0,
            deliveryMode: DeliveryMode::Immediate,
            quietHoursEnabled: false,
        );
        $recorder = app(RecordSourceRunOutcome::class);
        $failed = new RunOutcomeSignal(accessBlocked: false, failed: true, succeeded: false, cancelled: false);
        $alerts = fn (): array => NotificationOutboxModel::query()
            ->where('channel_id', $webhook)
            ->where('event_type', NotificationEventType::SourceHealth->value)
            ->orderBy('created_at')
            ->get()
            ->map(fn (NotificationOutboxModel $row): string => $row->payload['circuit_state'])
            ->all();

        // The pause after each failed run is 15, 30, 60 and 120 minutes.
        $recorder('just_join_it', $failed);
        CarbonImmutable::setTestNow('2026-12-16T07:15:00Z');
        $recorder('just_join_it', $failed);
        $this->assertSame([], $alerts(), 'Two failed runs are a blip, not an incident.');
        $this->assertSame('degraded', Source::query()->where('code', 'just_join_it')->sole()->health_status);

        CarbonImmutable::setTestNow('2026-12-16T07:45:00Z');
        $recorder('just_join_it', $failed);
        $this->assertSame(['open'], $alerts());
        $this->assertSame('incident', Source::query()->where('code', 'just_join_it')->sole()->health_status);

        CarbonImmutable::setTestNow('2026-12-16T08:45:00Z');
        $recorder('just_join_it', $failed);
        $this->assertSame(['open'], $alerts(), 'A further failed probe of the same incident stays quiet.');

        CarbonImmutable::setTestNow('2026-12-16T10:45:00Z');
        $recorder('just_join_it', new RunOutcomeSignal(accessBlocked: false, failed: false, succeeded: true, cancelled: false, discoveredCount: 5));
        $this->assertSame(['open', 'recovered'], $alerts());
    }

    private function createVerifiedWebhook(string $name): string
    {
        return app(CreateNotificationChannel::class)(
            userId: $this->admin->id,
            type: ChannelType::DiscordWebhook,
            name: $name,
            webhookUrl: 'https://discord.com/api/webhooks/123456789012345678/webhookSecretTokenForTest',
        )->channel->id;
    }

    private function createVerifiedDm(string $name): string
    {
        $transport = app(FakeChannelDeliveryTransport::class);
        $created = app(CreateNotificationChannel::class)(
            userId: $this->admin->id,
            type: ChannelType::DiscordDm,
            name: $name,
            discordUserId: '555666777888999000',
        );

        $delivered = $transport->deliveredForChannel($created->channel->id);
        $lastMessage = $delivered[count($delivered) - 1];
        $this->assertSame(1, preg_match('/Verification code: ([A-Z0-9]{6})/', $lastMessage->lines[1] ?? '', $matches));
        $code = $matches[1] ?? '';
        $this->assertNotSame('', $code);

        app(VerifyDiscordChannel::class)($this->admin->id, $created->channel->id, $code);

        return $created->channel->id;
    }
}

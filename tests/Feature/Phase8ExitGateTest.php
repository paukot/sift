<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Ingestion\Application\Data\PollRequest;
use App\Modules\Ingestion\Application\RunSourcePoll;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\RunSlot;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Notifications\Application\ClusterNotificationDataLoader;
use App\Modules\Notifications\Application\DeliverOutboxItem;
use App\Modules\Notifications\Domain\OutboxStatus;
use App\Modules\Notifications\Infrastructure\Fake\FakeChannelDeliveryTransport;
use App\Modules\Notifications\Infrastructure\Jobs\DeliverNotificationJob;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Domain\CircuitState;
use App\Modules\Sources\Domain\MetadataPermission;
use App\Modules\Sources\Domain\SourcePermissions;
use App\Shared\Http\HostResolver;
use App\Shared\Observability\CorrelationId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\DrainsFetchTasks;
use Tests\Support\FakeHostResolver;
use Tests\Support\FrozenClock;
use Tests\Support\OperatesSources;
use Tests\Support\SourceDetailPages;
use Tests\TestCase;

/**
 * The failure drills of Phase 8 (docs/10, section 11): a board changes its
 * markup, a delivery job is handed out twice, a worker dies mid-send and the
 * queue loses its contents.
 */
final class Phase8ExitGateTest extends TestCase
{
    use DrainsFetchTasks;
    use OperatesSources;
    use RefreshDatabase;

    private FrozenClock $clock;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->clock = $this->freezeClockAt('2026-12-11 10:00:00');
        $this->app->instance(HostResolver::class, new FakeHostResolver);
        $this->seedSources();
        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->admin = $this->signInAsAdmin();
    }

    private bool $sourceIsBroken = false;

    public function test_a_parser_regression_removes_nothing_and_opens_the_circuit(): void
    {
        config(['sift.sources.no_fluff_jobs.lists' => ['php'], 'sift.sources.no_fluff_jobs.pages_per_list' => 1]);
        app(SetSourceEnabled::class)('no_fluff_jobs', true);
        $markup = (string) file_get_contents(base_path('tests/Fixtures/Sources/no_fluff_jobs/list-page-1.html'));
        Http::fake(function (Request $request) use ($markup) {
            if (($offer = SourceDetailPages::response($request->url())) !== null) {
                return $offer;
            }

            return Http::response($this->sourceIsBroken ? '<html><body><h1>We redesigned!</h1></body></html>' : $markup, 200, ['Content-Type' => 'text/html']);
        });

        $this->poll('good');
        $known = SourceListing::query()->where('lifecycle_status', 'active')->count();
        $this->assertGreaterThan(0, $known);

        $this->sourceIsBroken = true;
        $statuses = [];

        for ($run = 1; $run <= 6; $run++) {
            $this->clock->travelTo($this->clock->now()->addMinutes(20));
            $this->travel(20)->minutes();
            $statuses[] = $this->poll('broken-'.$run)->status;
        }

        $this->assertNotContains(IngestionRunStatus::Succeeded, $statuses);
        $this->assertNotContains(IngestionRunStatus::Queued, $statuses, 'Each broken run must reach the source, not wait for the rate limit.');
        $this->assertSame($known, SourceListing::query()->where('lifecycle_status', 'active')->count(), 'A broken parser must never remove listings.');
        $this->assertNotSame(CircuitState::Closed->value, $this->source('no_fluff_jobs')->getRawOriginal('circuit_state'));

        $sent = count(Http::recorded());
        $this->clock->travelTo($this->clock->now()->addMinutes(1));
        $this->poll('after-open');
        $this->assertCount($sent, Http::recorded(), 'An open circuit sends nothing.');
    }

    public function test_a_delivery_job_handed_out_twice_sends_once(): void
    {
        $outboxId = $this->outbox(OutboxStatus::Pending);
        $job = new DeliverNotificationJob($outboxId);

        $job->handle(app(DeliverOutboxItem::class));
        $job->handle(app(DeliverOutboxItem::class));

        $this->assertCount(1, app(FakeChannelDeliveryTransport::class)->deliveredForChannel((string) DB::table('notification_channels')->value('id')));
        $this->assertSame(1, DB::table('notification_delivery_attempts')->count());
    }

    public function test_a_worker_that_died_mid_send_leaves_a_visible_failure_and_no_second_message(): void
    {
        Queue::fake();
        $stuck = $this->outbox(OutboxStatus::Sending, 'stuck');
        $fresh = $this->outbox(OutboxStatus::Sending, 'fresh');
        DB::table('notification_outbox')->where('id', $stuck)->update(['updated_at' => $this->clock->now()->subHour()]);

        $this->assertSame(0, Artisan::call('notifications:dispatch'));

        $row = DB::table('notification_outbox')->where('id', $stuck)->first();
        $this->assertNotNull($row);
        $this->assertSame([OutboxStatus::PermanentFailure->value, 'delivery_interrupted'], [$row->status, $row->last_error_code]);
        $this->assertSame(OutboxStatus::Sending->value, DB::table('notification_outbox')->where('id', $fresh)->value('status'));
        Queue::assertNothingPushed();
    }

    public function test_pending_work_survives_an_emptied_queue(): void
    {
        Queue::fake();
        $outboxId = $this->outbox(OutboxStatus::Pending);

        Artisan::call('notifications:dispatch');

        Queue::assertPushed(DeliverNotificationJob::class, static fn (DeliverNotificationJob $job): bool => $job->outboxId === $outboxId);
    }

    public function test_a_field_the_source_policy_forbids_never_reaches_a_notification(): void
    {
        config(['sift.sources.no_fluff_jobs.lists' => ['php'], 'sift.sources.no_fluff_jobs.pages_per_list' => 1]);
        app(SetSourceEnabled::class)('no_fluff_jobs', true);
        $markup = (string) file_get_contents(base_path('tests/Fixtures/Sources/no_fluff_jobs/list-page-1.html'));
        Http::fake(fn (Request $request) => SourceDetailPages::response($request->url()) ?? Http::response($markup, 200, ['Content-Type' => 'text/html']));
        $this->poll('good');

        $clusterId = (string) DB::table('salary_ranges')
            ->join('source_listings', 'source_listings.current_snapshot_id', '=', 'salary_ranges.snapshot_id')
            ->join('job_cluster_members', 'job_cluster_members.source_listing_id', '=', 'source_listings.id')
            ->value('job_cluster_members.cluster_id');
        $before = app(ClusterNotificationDataLoader::class)->loadMatchContext($clusterId);

        $policy = app(GetEffectivePolicy::class)('no_fluff_jobs');
        $this->assertNotNull($policy);
        app(PublishSourcePolicyVersion::class)('no_fluff_jobs', $policy->terms->withPermissions(new SourcePermissions(
            automatedAccess: true,
            metadata: [...$policy->terms->permissions->metadata, 'salary' => MetadataPermission::Denied],
        )));
        $after = app(ClusterNotificationDataLoader::class)->loadMatchContext($clusterId);

        $this->assertNotNull($before);
        $this->assertNotNull($after);
        $this->assertNotSame('Salary not disclosed', $before['salary_context']);
        $this->assertNotSame($before['salary_context'], $after['salary_context']);
        $this->assertSame($before['title'], $after['title']);
    }

    public function test_a_field_the_source_policy_forbids_is_never_stored(): void
    {
        config(['sift.sources.no_fluff_jobs.lists' => ['php'], 'sift.sources.no_fluff_jobs.pages_per_list' => 1]);
        app(SetSourceEnabled::class)('no_fluff_jobs', true);
        $policy = app(GetEffectivePolicy::class)('no_fluff_jobs');
        $this->assertNotNull($policy);
        app(PublishSourcePolicyVersion::class)('no_fluff_jobs', $policy->terms->withPermissions(new SourcePermissions(
            automatedAccess: true,
            metadata: [...$policy->terms->permissions->metadata, 'salary' => MetadataPermission::Denied, 'employer' => MetadataPermission::Denied],
        )));
        $markup = (string) file_get_contents(base_path('tests/Fixtures/Sources/no_fluff_jobs/list-page-1.html'));
        Http::fake(fn (Request $request) => SourceDetailPages::response($request->url()) ?? Http::response($markup, 200, ['Content-Type' => 'text/html']));

        $this->poll('good');

        $this->assertGreaterThan(0, DB::table('source_listings')->count());
        $this->assertSame(0, DB::table('salary_ranges')->count());
        $this->assertSame(0, DB::table('employers')->count());
    }

    private function poll(string $slot): IngestionRunRecord
    {
        $outcome = app(RunSourcePoll::class)(
            new PollRequest('no_fluff_jobs', RunSlot::manual('drill-run-'.$slot), CorrelationId::fromString('5f2504e0-4f89-41d3-9a0c-0305e82c3310')),
            1,
            1,
        );
        $this->drainFetchTasks($outcome->runId, '5f2504e0-4f89-41d3-9a0c-0305e82c3310');

        return IngestionRunRecord::query()->findOrFail($outcome->runId);
    }

    private function outbox(OutboxStatus $status, string $key = 'drill'): string
    {
        $channelId = DB::table('notification_channels')->value('id');

        if ($channelId === null) {
            $channelId = (string) Str::uuid7();
            DB::table('notification_channels')->insert([
                'id' => $channelId, 'user_id' => $this->admin->id, 'type' => 'discord_webhook', 'name' => 'Alerts',
                'verified_at' => $this->clock->now(), 'created_at' => $this->clock->now(), 'updated_at' => $this->clock->now(),
            ]);
        }

        $id = (string) Str::uuid7();
        DB::table('notification_outbox')->insert([
            'id' => $id, 'user_id' => $this->admin->id, 'channel_id' => $channelId, 'event_type' => 'new_match',
            'event_version' => 'v1', 'idempotency_key' => $key, 'status' => $status->value, 'payload' => '{"title":"Drill"}',
            'created_at' => $this->clock->now(), 'updated_at' => $this->clock->now(),
        ]);

        return $id;
    }
}

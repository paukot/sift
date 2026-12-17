<?php

namespace Tests\Feature\Operations;

use App\Models\User;
use App\Modules\Ingestion\Application\Contracts\FetchTaskRepository;
use App\Modules\Ingestion\Application\Data\NewFetchTask;
use App\Modules\Ingestion\Application\RunSourcePoll;
use App\Modules\Ingestion\Domain\FetchTaskState;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Infrastructure\Jobs\PollSource;
use App\Modules\Ingestion\Infrastructure\Models\FetchTaskRecord;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Shared\Clock\Clock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\OperatesSources;
use Tests\Support\PolicyFixtures;
use Tests\Support\RunsArtisanCommands;
use Tests\TestCase;

class SourceActionsTest extends TestCase
{
    use OperatesSources, RefreshDatabase, RunsArtisanCommands;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeClockAt('2026-12-11 12:00:30');
        $this->seedSources();
        $this->signInAsAdmin();
    }

    public function test_enabling_a_board_under_review_is_rejected_with_the_policy_status(): void
    {
        $this->app->make(PublishSourcePolicyVersion::class)(
            'pracuj_pl',
            PolicyFixtures::terms(status: SourcePolicyStatus::Reviewing, automatedAccess: false, allowedHosts: ['www.pracuj.pl']),
        );

        $response = $this->from(route('operations.sources.index'))
            ->patch(route('operations.sources.enabled.update', 'pracuj_pl'), ['enabled' => true]);

        $response->assertRedirect(route('operations.sources.index'))->assertSessionHas('error')->assertSessionHasNoErrors();
        $this->assertStringContainsString('REVIEWING', session('error'));
        $this->assertFalse($this->source('pracuj_pl')->enabled);
    }

    public function test_every_unapproved_real_board_refuses_to_be_enabled(): void
    {
        $this->app->make(PublishSourcePolicyVersion::class)(
            'pracuj_pl',
            PolicyFixtures::terms(status: SourcePolicyStatus::Reviewing, automatedAccess: false, allowedHosts: ['www.pracuj.pl']),
        );

        foreach (['pracuj_pl'] as $code) {
            $this->patch(route('operations.sources.enabled.update', $code), ['enabled' => true])
                ->assertSessionHas('error');

            $this->assertFalse($this->source($code)->enabled, "{$code} must stay disabled");
        }
    }

    public function test_restricted_boards_can_be_enabled_and_disabled(): void
    {
        foreach (['just_join_it', 'no_fluff_jobs', 'bulldogjob', 'the_protocol', 'pracuj_pl'] as $code) {
            $this->patch(route('operations.sources.enabled.update', $code), ['enabled' => true])
                ->assertSessionHas('success')
                ->assertSessionHasNoErrors();

            $this->assertTrue($this->source($code)->enabled, $code);

            $this->patch(route('operations.sources.enabled.update', $code), ['enabled' => false])
                ->assertSessionHas('success')
                ->assertSessionHasNoErrors();

            $this->assertFalse($this->source($code)->enabled, $code);
        }
    }

    public function test_disabling_a_source_works_and_the_next_poll_is_cancelled_without_any_acquisition(): void
    {
        Http::fake();

        $this->patch(route('operations.sources.enabled.update', 'fake_source'), ['enabled' => false])
            ->assertRedirect()
            ->assertSessionHas('success')
            ->assertSessionHasNoErrors();

        $this->assertFalse($this->source('fake_source')->enabled);

        $this->command('sources:poll', ['code' => 'fake_source', '--now' => true])->assertFailed();

        $run = IngestionRunRecord::query()->sole();
        $this->assertSame(IngestionRunStatus::Cancelled, $run->status);
        $this->assertSame(0, $run->requests_count);
        $this->assertSame(0, $run->discovered_count);
        Http::assertNothingSent();
    }

    public function test_a_poll_that_is_queued_before_the_switch_is_turned_off_is_cancelled_when_it_runs(): void
    {
        Queue::fake();
        $this->post(route('operations.sources.runs.store', 'fake_source'))->assertSessionHas('success');
        Queue::assertPushed(PollSource::class);

        Source::query()->where('code', 'fake_source')->update(['enabled' => false]);

        $queued = Queue::pushed(PollSource::class)->first();
        $this->assertInstanceOf(PollSource::class, $queued);
        $queued->handle($this->app->make(RunSourcePoll::class));

        $this->assertSame(IngestionRunStatus::Cancelled, IngestionRunRecord::query()->sole()->status);
    }

    public function test_disabling_a_source_cancels_its_active_fetch_tasks_and_finalises_the_fetching_run(): void
    {
        $run = $this->runOf('fake_source', IngestionRunStatus::Running, '2026-12-11 11:55:00+00');
        $run->forceFill(['metrics' => ['phase' => 'fetching']])->save();

        $tasks = $this->app->make(FetchTaskRepository::class);
        $now = $this->app->make(Clock::class)->now()->toDateTimeImmutable();
        $tasks->schedule(new NewFetchTask(
            sourceId: $run->source_id,
            runId: $run->id,
            externalId: 'fake-001',
            url: 'https://example.test/jobs/fake-001',
            priority: 100,
            maxAttempts: 3,
        ), $now);
        $entry = $tasks->backlog($run->source_id, 1)[0];
        $tasks->activate($run->id, [$entry->id => $now], $now);

        $this->patch(route('operations.sources.enabled.update', 'fake_source'), ['enabled' => false])
            ->assertRedirect()
            ->assertSessionHas('success');

        $task = FetchTaskRecord::query()->sole();
        $this->assertSame(FetchTaskState::Skipped, $task->state);
        $this->assertSame('cancelled', $task->last_error_code);

        $run->refresh();
        $this->assertSame(IngestionRunStatus::Cancelled, $run->status);
    }

    public function test_a_disabled_source_that_is_approved_can_be_enabled_again(): void
    {
        $this->source('fake_source')->forceFill(['enabled' => false])->save();

        $this->patch(route('operations.sources.enabled.update', 'fake_source'), ['enabled' => true])
            ->assertSessionHas('success')
            ->assertSessionHasNoErrors();

        $this->assertTrue($this->source('fake_source')->enabled);
    }

    public function test_the_enabled_flag_is_required_and_boolean(): void
    {
        $this->patch(route('operations.sources.enabled.update', 'fake_source'), [])->assertSessionHasErrors('enabled');
        $this->patch(route('operations.sources.enabled.update', 'fake_source'), ['enabled' => 'maybe'])->assertSessionHasErrors('enabled');

        $this->assertTrue($this->source('fake_source')->enabled);
    }

    public function test_changing_an_unknown_source_is_not_found(): void
    {
        $this->patch(route('operations.sources.enabled.update', 'no_such_board'), ['enabled' => false])->assertNotFound();
        $this->post(route('operations.sources.runs.store', 'no_such_board'))->assertNotFound();
    }

    public function test_run_now_queues_a_poll_on_the_poll_queue_for_the_fake_source(): void
    {
        Queue::fake();

        $this->post(route('operations.sources.runs.store', 'fake_source'))
            ->assertRedirect()
            ->assertSessionHas('success');

        Queue::assertPushedOn('poll', PollSource::class);
        Queue::assertPushed(PollSource::class, 1);
    }

    public function test_run_now_dispatches_nothing_for_a_board_under_review_and_explains_why(): void
    {
        Queue::fake();
        $this->app->make(PublishSourcePolicyVersion::class)(
            'pracuj_pl',
            PolicyFixtures::terms(status: SourcePolicyStatus::Reviewing, automatedAccess: false, allowedHosts: ['www.pracuj.pl']),
        );

        $this->post(route('operations.sources.runs.store', 'pracuj_pl'))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertStringContainsString('REVIEWING', session('error'));
        Queue::assertNothingPushed();
    }

    public function test_run_now_dispatches_nothing_for_a_disabled_source(): void
    {
        Queue::fake();
        $this->source('fake_source')->forceFill(['enabled' => false])->save();

        $this->post(route('operations.sources.runs.store', 'fake_source'))->assertSessionHas('error');

        Queue::assertNothingPushed();
    }

    public function test_run_now_is_refused_with_an_explanation_while_a_poll_is_queued_or_running(): void
    {
        Queue::fake();
        $this->runOf('fake_source', IngestionRunStatus::Queued, '2026-12-11 11:50:00+00');

        $this->post(route('operations.sources.runs.store', 'fake_source'))
            ->assertRedirect()
            ->assertSessionHas('error')
            ->assertSessionMissing('success');

        $this->assertStringContainsString('already queued or running', session('error'));
        Queue::assertNothingPushed();
    }

    public function test_run_all_queues_every_enabled_source_and_leaves_disabled_ones_alone(): void
    {
        Queue::fake();
        Source::query()->update(['enabled' => false]);
        $this->source('fake_source')->forceFill(['enabled' => true])->save();

        $this->post(route('operations.sources.runs.store-all'))
            ->assertRedirect()
            ->assertSessionHas('success')
            ->assertSessionMissing('error');

        Queue::assertPushed(PollSource::class, 1);
    }

    public function test_run_all_reports_the_sources_it_could_not_queue(): void
    {
        Queue::fake();
        Source::query()->update(['enabled' => false]);
        $this->source('fake_source')->forceFill(['enabled' => true])->save();

        $this->post(route('operations.sources.runs.store-all'))->assertSessionHas('success');
        $this->post(route('operations.sources.runs.store-all'))
            ->assertSessionHas('error')
            ->assertSessionMissing('success');

        Queue::assertPushed(PollSource::class, 1);
    }

    public function test_run_all_says_so_when_no_source_is_enabled(): void
    {
        Queue::fake();
        Source::query()->update(['enabled' => false]);

        $this->post(route('operations.sources.runs.store-all'))->assertSessionHas('error');

        Queue::assertNothingPushed();
    }

    public function test_run_all_is_for_the_admin_only(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('operations.sources.runs.store-all'))->assertForbidden();
    }

    public function test_an_unfinished_run_older_than_the_unique_lock_does_not_block_run_now(): void
    {
        Queue::fake();
        $this->runOf('fake_source', IngestionRunStatus::Running, '2026-12-11 11:00:00+00');

        $this->post(route('operations.sources.runs.store', 'fake_source'))->assertSessionHas('success');

        Queue::assertPushed(PollSource::class, 1);
    }

    public function test_a_queued_manual_run_ends_as_a_visible_succeeded_run_without_any_http_request(): void
    {
        Http::fake();

        $this->post(route('operations.sources.runs.store', 'fake_source'))->assertSessionHas('success');

        $this->get(route('operations.sources.show', 'fake_source'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('runs.items.0.status', 'succeeded')
                ->where('runs.items.0.trigger', 'manual')
                ->where('runs.items.0.counts.discovered', 3)
                ->where('runs.items.0.counts.requests', 0)
                ->where('source.state', 'healthy')
            );

        Http::assertNothingSent();
    }
}

<?php

namespace Tests\Feature\Ingestion;

use App\Modules\Ingestion\Application\DispatchDueSourcePolls;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\PollSchedule;
use App\Modules\Ingestion\Infrastructure\Jobs\PollSource;
use App\Modules\Ingestion\Infrastructure\Models\IngestionErrorRecord;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Sources\Application\Contracts\SourceHttpClientFactory;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Application\SourceAdapterRegistry;
use App\Modules\Sources\Domain\Failure\RetryableTransport;
use App\Modules\Sources\Domain\PollingWindow;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Infrastructure\Adapters\Fake\FakeSourceAdapter;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Sources\Infrastructure\Models\SourcePolicyRecord;
use App\Shared\Clock\Clock;
use App\Shared\Observability\CorrelationId;
use App\Shared\Observability\LogContext;
use Database\Seeders\SourceSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CapturesLogs;
use Tests\Support\FrozenClock;
use Tests\Support\PolicyFixtures;
use Tests\Support\RunsArtisanCommands;
use Tests\Support\ScriptedSourceAdapter;
use Tests\Support\ScriptedSourceAdapterFactory;
use Tests\TestCase;

class SourceScheduleTest extends TestCase
{
    use CapturesLogs, RefreshDatabase, RunsArtisanCommands;

    private const CORRELATION = '3f2504e0-4f89-41d3-9a0c-0305e82c3301';

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = new FrozenClock('2026-12-11 12:00:00');
        $this->app->instance(Clock::class, $this->clock);
        $this->app->make(SourceSeeder::class)->setContainer($this->app)();
    }

    /**
     * @return list<string>
     */
    private function dispatchedSourceCodes(): array
    {
        $codes = [];

        Queue::pushed(PollSource::class)->each(function (PollSource $job) use (&$codes): void {
            $codes[] = $job->sourceCode;
        });

        return $codes;
    }

    private function fakeSourceJitter(): int
    {
        return $this->app->make(PollSchedule::class)->jitterSecondsFor('fake_source');
    }

    public function test_only_the_approved_enabled_source_with_an_adapter_is_dispatched(): void
    {
        Queue::fake();

        $this->command('sources:schedule')->assertSuccessful();

        $this->assertSame(['fake_source'], $this->dispatchedSourceCodes());
        Queue::assertPushedOn('poll', PollSource::class, fn (PollSource $job): bool => $job->slot === 'scheduled:2026-12-11T12:00');
    }

    public function test_boards_that_are_enabled_but_still_under_review_are_not_dispatched(): void
    {
        Queue::fake();
        $this->app->make(PublishSourcePolicyVersion::class)(
            'pracuj_pl',
            PolicyFixtures::terms(status: SourcePolicyStatus::Reviewing, automatedAccess: false, allowedHosts: ['www.pracuj.pl']),
        );
        Source::query()->whereNot('code', 'fake_source')->update(['enabled' => true]);

        $this->command('sources:schedule')->assertSuccessful();

        $dispatched = $this->dispatchedSourceCodes();
        sort($dispatched);
        $this->assertSame(['bulldogjob', 'fake_source', 'just_join_it', 'no_fluff_jobs', 'the_protocol'], $dispatched);
    }

    public function test_a_disabled_source_is_not_dispatched(): void
    {
        Queue::fake();
        $this->app->make(SetSourceEnabled::class)('fake_source', false);

        $this->command('sources:schedule')->assertSuccessful();

        Queue::assertNothingPushed();
    }

    public function test_an_approved_source_with_an_expired_review_is_not_dispatched(): void
    {
        Queue::fake();
        $this->clock->travelTo('2100-01-02 00:00:00');

        $this->command('sources:schedule')->assertSuccessful();

        Queue::assertNothingPushed();
    }

    public function test_an_approved_enabled_source_without_an_adapter_is_not_dispatched(): void
    {
        Queue::fake();
        $source = Source::factory()->enabled()->create(['code' => 'adapterless']);
        SourcePolicyRecord::factory()->approved()->create(['source_id' => $source->id, 'next_review_at' => '2027-03-11 00:00:00+00']);

        $this->command('sources:schedule')->assertSuccessful();

        $this->assertSame(['fake_source'], $this->dispatchedSourceCodes());
    }

    private function giveFakeSourceWorkingHours(): void
    {
        $policy = $this->app->make(GetEffectivePolicy::class)('fake_source');
        $this->assertNotNull($policy);

        $this->app->make(PublishSourcePolicyVersion::class)('fake_source', $policy->terms->withPollingWindow(PollingWindow::workingHours()));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function scheduleMoments(): array
    {
        return [
            'before opening' => ['2026-12-11 06:59:00', false],
            'at opening' => ['2026-12-11 07:00:00', true],
            'the last open minute' => ['2026-12-11 16:59:00', true],
            'at closing' => ['2026-12-11 17:00:00', false],
            'in the middle of the night' => ['2026-12-11 23:00:00', false],
            'on Saturday' => ['2026-12-12 10:00:00', false],
            'on Sunday' => ['2026-12-13 10:00:00', false],
            'Monday at opening' => ['2026-12-14 07:00:00', true],
            'Monday in summer time just before opening' => ['2027-06-14 05:59:00', false],
            'Monday in summer time at opening' => ['2027-06-14 06:00:00', true],
        ];
    }

    #[DataProvider('scheduleMoments')]
    public function test_a_source_is_dispatched_only_while_its_polling_window_is_open(string $at, bool $dispatched): void
    {
        Queue::fake();
        $this->giveFakeSourceWorkingHours();
        $this->clock->travelTo($at);

        $this->command('sources:schedule')->assertSuccessful();

        $this->assertSame($dispatched ? ['fake_source'] : [], $this->dispatchedSourceCodes(), $at);
    }

    public function test_a_closed_window_leaves_no_run_no_error_and_no_job_and_logs_at_debug_level(): void
    {
        Queue::fake();
        $this->captureLogs();
        $this->giveFakeSourceWorkingHours();
        $this->clock->travelTo('2026-12-11 17:00:00');

        $this->command('sources:schedule')->assertSuccessful();

        Queue::assertNothingPushed();
        $this->assertSame(0, IngestionRunRecord::query()->count());
        $this->assertSame(0, IngestionErrorRecord::query()->count());
        $this->assertSame('unknown', Source::query()->where('code', 'fake_source')->sole()->health_status);

        $records = $this->capturedRecords('scheduler.source.skipped');
        $this->assertCount(1, $records);
        $this->assertSame('debug', strtolower($records[0]->level->getName()));
        $this->assertSame('fake_source', $records[0]->context['source_code']);
        $this->assertSame('outside_polling_window', $records[0]->context['reason']);
        $this->assertSame('2026-12-14T07:00:00Z', $records[0]->context['next_opening_at']);
    }

    public function test_a_source_without_a_polling_window_is_dispatched_at_night(): void
    {
        Queue::fake();
        $this->clock->travelTo('2026-12-13 02:00:00');

        $this->command('sources:schedule')->assertSuccessful();

        $this->assertSame(['fake_source'], $this->dispatchedSourceCodes());
    }

    public function test_the_first_poll_after_a_closed_weekend_goes_out_when_the_window_opens(): void
    {
        Queue::fake();
        $this->giveFakeSourceWorkingHours();
        $fake = Source::query()->where('code', 'fake_source')->sole();
        IngestionRunRecord::factory()->create([
            'source_id' => $fake->id,
            'source_policy_id' => $fake->policies()->whereNull('effective_to')->sole()->id,
            'status' => IngestionRunStatus::Succeeded,
            'started_at' => '2026-12-11 16:45:00+00',
            'finished_at' => '2026-12-11 16:45:00+00',
            'created_at' => '2026-12-11 16:45:00+00',
        ]);

        $this->clock->travelTo('2026-12-13 12:00:00');
        $this->command('sources:schedule')->assertSuccessful();
        Queue::assertNothingPushed();

        $this->clock->travelTo('2026-12-14 07:00:00');
        $this->command('sources:schedule')->assertSuccessful();
        $this->assertSame(['fake_source'], $this->dispatchedSourceCodes());
    }

    public function test_a_source_is_dispatched_again_only_when_its_interval_and_jitter_have_passed(): void
    {
        Queue::fake();
        $fake = Source::query()->where('code', 'fake_source')->sole();
        IngestionRunRecord::factory()->create([
            'source_id' => $fake->id,
            'source_policy_id' => $fake->policies()->whereNull('effective_to')->sole()->id,
            'created_at' => '2026-12-11 12:00:00+00',
        ]);
        $dueAfter = 60 + $this->fakeSourceJitter();

        $this->clock->travelTo((new \DateTimeImmutable('2026-12-11 12:00:00+00'))->modify('+'.($dueAfter - 1).' seconds')->format('c'));
        $this->command('sources:schedule')->assertSuccessful();
        Queue::assertNothingPushed();

        $this->clock->travelTo((new \DateTimeImmutable('2026-12-11 12:00:00+00'))->modify('+'.$dueAfter.' seconds')->format('c'));
        $this->command('sources:schedule')->assertSuccessful();
        $this->assertSame(['fake_source'], $this->dispatchedSourceCodes());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function fakeSourceRun(IngestionRunStatus $status, string $finishedAt, array $attributes = []): IngestionRunRecord
    {
        $fake = Source::query()->where('code', 'fake_source')->sole();
        $final = $status->isTerminal();

        return IngestionRunRecord::factory()->create([
            'source_id' => $fake->id,
            'source_policy_id' => $fake->policies()->whereNull('effective_to')->sole()->id,
            'status' => $status,
            'started_at' => $final ? $finishedAt : null,
            'finished_at' => $final ? $finishedAt : null,
            'created_at' => $finishedAt,
            'updated_at' => $finishedAt,
            ...$attributes,
        ]);
    }

    public function test_a_source_whose_latest_run_was_blocked_is_polled_again_without_the_admin(): void
    {
        Queue::fake();
        $this->fakeSourceRun(IngestionRunStatus::Blocked, '2026-12-11 10:00:00+00');
        $this->clock->travelTo('2026-12-11 12:00:00');

        $this->command('sources:schedule')->assertSuccessful();

        $this->assertSame(['fake_source'], $this->dispatchedSourceCodes());
    }

    public function test_an_incident_alone_does_not_hold_a_source_back(): void
    {
        Queue::fake();
        $this->fakeSourceRun(IngestionRunStatus::Succeeded, '2026-12-11 10:00:00+00');
        Source::query()->where('code', 'fake_source')->update(['health_status' => 'incident']);

        $this->command('sources:schedule')->assertSuccessful();

        $this->assertSame(['fake_source'], $this->dispatchedSourceCodes());
    }

    public function test_a_paused_source_is_probed_when_its_pause_ends_without_waiting_for_the_poll_interval(): void
    {
        Queue::fake();
        config(['sift.schedule.intervals.fake_source' => 240]);
        $this->app->forgetInstance(PollSchedule::class);
        $this->fakeSourceRun(IngestionRunStatus::Failed, '2026-12-11 12:00:00+00');
        $pause = ['circuit_state' => 'open', 'circuit_reason' => 'consecutive_failed_runs', 'circuit_opened_at' => '2026-12-11 12:00:00+00', 'circuit_cooldown_seconds' => 900];
        Source::query()->where('code', 'fake_source')->update($pause);

        $this->clock->travelTo('2026-12-11 12:14:59');
        $this->command('sources:schedule')->assertSuccessful();
        Queue::assertNothingPushed();

        // Without a pause the next poll would be hours away.
        Source::query()->where('code', 'fake_source')->update(['circuit_state' => 'closed', 'circuit_opened_at' => null, 'circuit_cooldown_seconds' => null]);
        $this->clock->travelTo('2026-12-11 12:15:00');
        $this->command('sources:schedule')->assertSuccessful();
        Queue::assertNothingPushed();

        Source::query()->where('code', 'fake_source')->update($pause);
        $this->command('sources:schedule')->assertSuccessful();
        $this->assertSame(['fake_source'], $this->dispatchedSourceCodes());
    }

    public function test_a_successful_run_after_a_blocked_one_is_followed_by_the_next_poll(): void
    {
        Queue::fake();
        $this->fakeSourceRun(IngestionRunStatus::Blocked, '2026-12-11 09:00:00+00');
        $this->fakeSourceRun(IngestionRunStatus::Succeeded, '2026-12-11 10:00:00+00');

        $this->command('sources:schedule')->assertSuccessful();

        $this->assertSame(['fake_source'], $this->dispatchedSourceCodes());
    }

    public function test_a_retry_after_hint_holds_the_source_until_it_has_passed_even_when_it_is_due(): void
    {
        Queue::fake();
        $this->fakeSourceRun(IngestionRunStatus::Failed, '2026-12-11 10:00:00+00', ['retry_not_before' => '2026-12-11 14:00:00+00']);

        $this->clock->travelTo('2026-12-11 13:59:59');
        $this->command('sources:schedule')->assertSuccessful();
        Queue::assertNothingPushed();

        $this->clock->travelTo('2026-12-11 14:00:00');
        $this->command('sources:schedule')->assertSuccessful();
        $this->assertSame(['fake_source'], $this->dispatchedSourceCodes());
    }

    public function test_a_source_with_an_open_fetching_run_is_not_polled_again_until_it_finishes(): void
    {
        Queue::fake();
        $this->fakeSourceRun(IngestionRunStatus::Running, '2026-12-11 10:00:00+00', [
            'metrics' => ['phase' => 'fetching'],
        ]);

        $this->command('sources:schedule')->assertSuccessful();

        Queue::assertNothingPushed();
    }

    public function test_a_failed_run_without_a_hint_does_not_hold_the_source(): void
    {
        Queue::fake();
        $this->fakeSourceRun(IngestionRunStatus::Failed, '2026-12-11 10:00:00+00');

        $this->command('sources:schedule')->assertSuccessful();

        $this->assertSame(['fake_source'], $this->dispatchedSourceCodes());
    }

    public function test_repeated_ticks_while_a_poll_is_queued_do_not_stack_up_jobs(): void
    {
        Queue::fake();

        $this->command('sources:schedule')->assertSuccessful();
        $this->command('sources:schedule')->assertSuccessful();

        $this->assertSame(['fake_source'], $this->dispatchedSourceCodes(), 'The job is unique per source while it is queued.');
        $slots = Queue::pushed(PollSource::class)->map(fn (PollSource $job): string => $job->slot)->unique()->values()->all();
        $this->assertSame(['scheduled:2026-12-11T12:00'], $slots);
    }

    public function test_the_dispatch_decision_is_deterministic_for_a_frozen_clock(): void
    {
        Queue::fake();
        $first = $this->app->make(DispatchDueSourcePolls::class)(CorrelationId::generate());
        $second = $this->app->make(DispatchDueSourcePolls::class)(CorrelationId::generate());

        $this->assertSame(['fake_source'], $first);
        $this->assertSame($first, $second);
    }

    public function test_the_correlation_id_of_the_command_is_carried_in_the_job(): void
    {
        Queue::fake();
        $this->app->make(LogContext::class)->useCorrelationId(CorrelationId::fromString(self::CORRELATION));

        $this->command('sources:schedule')->assertSuccessful();

        Queue::assertPushed(PollSource::class, fn (PollSource $job): bool => $job->correlationId === self::CORRELATION);
    }

    public function test_a_command_without_a_correlation_id_starts_one(): void
    {
        Queue::fake();

        $this->command('sources:schedule')->assertSuccessful();

        Queue::assertPushed(PollSource::class, fn (PollSource $job): bool => CorrelationId::tryFromString($job->correlationId) !== null);
    }

    public function test_scheduler_to_queue_to_adapter_leaves_a_succeeded_run_and_logs_the_correlation_id(): void
    {
        Http::fake();
        $this->captureLogs();
        $this->app->make(LogContext::class)->useCorrelationId(CorrelationId::fromString(self::CORRELATION));

        $this->command('sources:schedule')->expectsOutputToContain('fake_source')->assertSuccessful();

        Http::assertNothingSent();

        $run = IngestionRunRecord::query()->sole();
        $this->assertSame(IngestionRunStatus::Succeeded, $run->status);
        $this->assertSame(3, $run->discovered_count);
        $this->assertSame(self::CORRELATION, $run->correlation_id);
        $this->assertSame('scheduled', $run->trigger->value);

        $dispatched = $this->capturedRecords('scheduler.sources.dispatched');
        $this->assertSame(self::CORRELATION, $dispatched[0]->context['correlation_id']);
        $this->assertSame(['fake_source'], $dispatched[0]->context['dispatched']);

        $finished = $this->capturedRecords('ingestion.run.finished');
        $this->assertCount(1, $finished);
        $this->assertSame(self::CORRELATION, $finished[0]->context['correlation_id']);
        $this->assertSame($run->id, $finished[0]->context['ingestion_run_id']);
    }

    public function test_the_scheduler_is_registered_every_minute_without_overlap_on_one_server(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains((string) $event->command, 'sources:schedule'));

        $event = $events->sole();

        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertTrue($event->onOneServer);
    }

    public function test_the_manual_command_runs_the_fake_source_now(): void
    {
        Http::fake();

        $this->command('sources:poll', ['code' => 'fake_source', '--now' => true])
            ->expectsOutputToContain('succeeded')
            ->assertSuccessful();

        Http::assertNothingSent();
        $run = IngestionRunRecord::query()->sole();
        $this->assertSame('manual', $run->trigger->value);
        $this->assertSame(3, $run->discovered_count);
    }

    public function test_the_manual_command_explains_a_run_that_a_synchronous_poll_could_not_retry(): void
    {
        $adapter = new ScriptedSourceAdapter(
            new FakeSourceAdapter($this->clock),
            fn () => throw new RetryableTransport('The source timed out.', 'fake_source', 'timeout'),
        );
        $this->app->singleton(
            SourceAdapterRegistry::class,
            fn ($app): SourceAdapterRegistry => new SourceAdapterRegistry(
                ['fake_source' => new ScriptedSourceAdapterFactory($adapter)],
                $app->make(SourceHttpClientFactory::class),
            ),
        );

        $this->command('sources:poll', ['code' => 'fake_source', '--now' => true])
            ->expectsOutputToContain('left the run queued')
            ->assertFailed();

        $this->assertSame(IngestionRunStatus::Queued, IngestionRunRecord::query()->sole()->status);
    }

    public function test_the_manual_command_queues_a_poll_without_now(): void
    {
        Queue::fake();

        $this->command('sources:poll', ['code' => 'fake_source'])->assertSuccessful();

        Queue::assertPushedOn('poll', PollSource::class);
        $this->assertSame(0, IngestionRunRecord::query()->count());
    }

    public function test_the_manual_command_reports_a_blocked_board_and_sends_nothing(): void
    {
        Http::fake();
        $this->app->make(PublishSourcePolicyVersion::class)(
            'pracuj_pl',
            PolicyFixtures::terms(status: SourcePolicyStatus::Reviewing, automatedAccess: false, allowedHosts: ['www.pracuj.pl']),
        );

        $this->command('sources:poll', ['code' => 'pracuj_pl', '--now' => true])
            ->expectsOutputToContain('blocked')
            ->assertFailed();

        Http::assertNothingSent();
        $this->assertSame(IngestionRunStatus::Blocked, IngestionRunRecord::query()->sole()->status);
    }

    #[DataProvider('invalidCodes')]
    public function test_the_manual_command_rejects_malformed_codes(string $code): void
    {
        $this->command('sources:poll', ['code' => $code, '--now' => true])->assertExitCode(2);

        $this->assertSame(0, IngestionRunRecord::query()->count());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidCodes(): array
    {
        return ['uppercase' => ['Fake_Source'], 'path' => ['../etc'], 'space' => ['fake source']];
    }

    public function test_the_manual_command_reports_an_unknown_source(): void
    {
        $this->command('sources:poll', ['code' => 'does_not_exist', '--now' => true])
            ->expectsOutputToContain('No source is registered')
            ->assertFailed();
    }
}

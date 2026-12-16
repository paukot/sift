<?php

namespace Tests\Feature\Operations;

use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Infrastructure\Jobs\PollSource;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Domain\PollingWindow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\Support\FrozenClock;
use Tests\Support\OperatesSources;
use Tests\Support\RunsArtisanCommands;
use Tests\TestCase;

/**
 * The polling window on the operations pages and the manual run. Friday
 * 2026-12-11 is winter time, so the window is open from 07:00 to 17:00 UTC.
 */
class PollingWindowOperationsTest extends TestCase
{
    use OperatesSources, RefreshDatabase, RunsArtisanCommands;

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = $this->freezeClockAt('2026-12-11 12:00:30');
        $this->seedSources();
        $this->signInAsAdmin();

        $policy = $this->app->make(GetEffectivePolicy::class)('fake_source');
        $this->assertNotNull($policy);
        $this->app->make(PublishSourcePolicyVersion::class)('fake_source', $policy->terms->withPollingWindow(PollingWindow::workingHours()));
    }

    /**
     * @return array<string, mixed>
     */
    private function rowOf(mixed $sources, string $code): array
    {
        $sources = $sources instanceof Collection ? $sources->all() : $sources;
        $this->assertIsArray($sources);

        foreach ($sources as $row) {
            if (is_array($row) && ($row['code'] ?? null) === $code) {
                return $row;
            }
        }

        $this->fail("The page has no source row for {$code}.");
    }

    public function test_run_now_inside_the_window_queues_a_poll(): void
    {
        Queue::fake();

        $this->post(route('operations.sources.runs.store', 'fake_source'))->assertSessionHas('success');

        Queue::assertPushed(PollSource::class, 1);
    }

    public function test_run_now_outside_the_window_polls_the_source_anyway(): void
    {
        $this->clock->travelTo('2026-12-11 23:30:00');

        $this->post(route('operations.sources.runs.store', 'fake_source'))->assertSessionHas('success');

        $run = IngestionRunRecord::query()->sole();
        $this->assertSame(IngestionRunStatus::Succeeded, $run->status);
    }

    public function test_run_now_pauses_for_ten_minutes_for_that_source_only(): void
    {
        $this->post(route('operations.sources.runs.store', 'fake_source'))->assertSessionHas('success');
        $this->clock->travelTo('2026-12-11 12:09:00');
        $this->post(route('operations.sources.runs.store', 'fake_source'))->assertSessionHas('error');

        $message = session('error');
        $this->assertIsString($message);
        $this->assertStringContainsString('try again in 2 min', $message);
        $this->get(route('operations.sources.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('sources', fn ($sources): bool => $this->rowOf($sources, 'fake_source')['run']['availableAt'] === '2026-12-11T12:10:30Z'
                    && $this->rowOf($sources, 'no_fluff_jobs')['run']['availableAt'] === null)
            );
        $this->assertSame(1, IngestionRunRecord::query()->count());

        $this->clock->travelTo('2026-12-11 12:10:30');
        $this->post(route('operations.sources.runs.store', 'fake_source'))->assertSessionHas('success');
        $this->assertSame(2, IngestionRunRecord::query()->count());
    }

    public function test_the_pause_holds_when_the_cache_returns_the_time_as_text(): void
    {
        Queue::fake();
        // Redis stores a number as it is and hands it back as a string; the array store does not.
        cache()->put('sources:manual-run-cooldown:fake_source', (string) ($this->clock->now()->getTimestamp() + 600), 600);

        $this->post(route('operations.sources.runs.store', 'fake_source'))->assertSessionHas('error');

        Queue::assertNothingPushed();
    }

    public function test_run_now_outside_the_window_still_refuses_a_disabled_source(): void
    {
        Queue::fake();
        $this->clock->travelTo('2026-12-11 23:30:00');
        $this->app->make(SetSourceEnabled::class)('fake_source', false);

        $this->post(route('operations.sources.runs.store', 'fake_source'))->assertSessionHas('error');

        Queue::assertNothingPushed();
    }

    public function test_the_manual_poll_command_outside_the_window_sends_nothing(): void
    {
        Http::fake();
        $this->clock->travelTo('2026-12-12 10:00:00');

        $this->command('sources:poll', ['code' => 'fake_source', '--now' => true])->run();

        Http::assertNothingSent();
        $run = IngestionRunRecord::query()->sole();
        $this->assertSame(IngestionRunStatus::Cancelled, $run->status);
        $this->assertSame(0, $run->requests_count);
        $this->assertSame(0, $run->error_count);
    }

    public function test_the_index_shows_an_open_window(): void
    {
        $this->get(route('operations.sources.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('sources', function ($sources): bool {
                    $row = $this->rowOf($sources, 'fake_source');

                    return $row['pollingWindow'] === [
                        'description' => 'Mon-Fri 08:00-18:00 Europe/Warsaw',
                        'open' => true,
                        'nextOpeningAt' => null,
                    ] && $row['run']['allowed'] === true;
                })
            );
    }

    public function test_the_index_shows_the_next_opening_of_a_closed_window_and_still_offers_run_now(): void
    {
        $this->clock->travelTo('2026-12-12 10:00:00');

        $this->get(route('operations.sources.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('sources', function ($sources): bool {
                    $row = $this->rowOf($sources, 'fake_source');

                    return $row['pollingWindow'] === [
                        'description' => 'Mon-Fri 08:00-18:00 Europe/Warsaw',
                        'open' => false,
                        'nextOpeningAt' => '2026-12-14T07:00:00Z',
                    ] && $row['run']['allowed'] === true && $row['run']['reason'] === null;
                })
            );
    }

    public function test_every_seeded_board_carries_the_working_hours_window(): void
    {
        $this->get(route('operations.sources.show', 'no_fluff_jobs'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('source.pollingWindow.description', 'Mon-Fri 08:00-18:00 Europe/Warsaw')
                ->where('policy.pollingWindow', 'Mon-Fri 08:00-18:00 Europe/Warsaw')
            );

        $this->get(route('operations.sources.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('sources', function ($sources): bool {
                    foreach (['no_fluff_jobs', 'just_join_it', 'the_protocol', 'bulldogjob', 'pracuj_pl'] as $code) {
                        if (($this->rowOf($sources, $code)['pollingWindow']['description'] ?? null) !== 'Mon-Fri 08:00-18:00 Europe/Warsaw') {
                            return false;
                        }
                    }

                    return true;
                })
            );
    }

    public function test_the_show_page_carries_the_window_of_the_policy_and_the_source(): void
    {
        $this->get(route('operations.sources.show', 'fake_source'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('source.pollingWindow.open', true)
                ->where('policy.pollingWindow', 'Mon-Fri 08:00-18:00 Europe/Warsaw')
            );
    }

    public function test_a_closed_window_does_not_degrade_a_source_that_succeeded_before_closing(): void
    {
        $this->runOf('fake_source', IngestionRunStatus::Succeeded, '2026-12-11 16:59:00');
        $this->clock->travelTo('2026-12-12 12:00:00');

        $this->get(route('operations.sources.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('sources', fn ($sources): bool => $this->rowOf($sources, 'fake_source')['state'] === 'healthy')
                ->where('counts.degraded', 0)
            );
    }

    public function test_a_deferred_run_does_not_change_the_health_of_the_source(): void
    {
        $this->runOf('fake_source', IngestionRunStatus::Succeeded, '2026-12-11 16:59:00');
        $this->runOf('fake_source', IngestionRunStatus::Cancelled, '2026-12-11 17:00:05', ['metrics' => ['reason' => 'outside_polling_window']]);
        $this->clock->travelTo('2026-12-11 23:00:00');

        $this->get(route('operations.sources.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('sources', fn ($sources): bool => $this->rowOf($sources, 'fake_source')['state'] === 'healthy')
            );
    }

    public function test_staleness_counts_only_the_time_the_window_was_open(): void
    {
        $this->runOf('fake_source', IngestionRunStatus::Succeeded, '2026-12-11 16:59:00');

        foreach (['2026-12-14 07:00:30' => 'healthy', '2026-12-14 07:01:00' => 'healthy', '2026-12-14 07:01:01' => 'degraded'] as $at => $expected) {
            $this->clock->travelTo($at);

            $this->get(route('operations.sources.index'))
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->where('sources', fn ($sources): bool => $this->rowOf($sources, 'fake_source')['state'] === $expected)
                );
        }
    }

    public function test_a_closed_window_alone_does_not_block_a_source_that_never_ran(): void
    {
        $this->clock->travelTo('2026-12-13 03:00:00');

        $this->get(route('operations.sources.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('sources', fn ($sources): bool => $this->rowOf($sources, 'fake_source')['state'] === 'never_run')
            );
    }

    public function test_a_window_saved_in_settings_decides_when_the_scheduler_polls_a_board(): void
    {
        Queue::fake();
        $this->app->make(SetSourceEnabled::class)('pracuj_pl', true);
        $this->put(route('settings.update', 'collection'), [
            'pracuj_pl_window_own' => true,
            'pracuj_pl_window_days' => [6],
            'pracuj_pl_window_start' => '20:00',
            'pracuj_pl_window_end' => '23:00',
            'pracuj_pl_window_timezone' => 'UTC',
        ])->assertSessionHasNoErrors();

        // Friday noon: inside working hours, but outside the board's own window.
        $this->command('sources:schedule')->assertSuccessful()->run();
        Queue::assertNotPushed(PollSource::class, fn (PollSource $job): bool => $this->polls($job, 'pracuj_pl'));

        $this->clock->travelTo('2026-12-12 21:00:00');
        $this->command('sources:schedule')->assertSuccessful()->run();
        Queue::assertPushed(PollSource::class, fn (PollSource $job): bool => $this->polls($job, 'pracuj_pl'));

        $this->get(route('operations.sources.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('sources', fn ($sources): bool => $this->rowOf($sources, 'pracuj_pl')['pollingWindow'] === [
                    'description' => 'Sat 20:00-23:00 UTC',
                    'open' => true,
                    'nextOpeningAt' => null,
                ] && $this->rowOf($sources, 'pracuj_pl')['policy']['version'] === 2)
            );
    }

    public function test_any_time_lets_the_scheduler_poll_a_board_at_night_and_shows_no_window(): void
    {
        Queue::fake();
        $this->app->make(SetSourceEnabled::class)('pracuj_pl', true);
        $this->put(route('settings.update', 'collection'), ['collection_window_any_time' => true])->assertSessionHasNoErrors();
        $this->clock->travelTo('2026-12-13 03:00:00');

        $this->command('sources:schedule')->assertSuccessful()->run();

        Queue::assertPushed(PollSource::class, fn (PollSource $job): bool => $this->polls($job, 'pracuj_pl'));
        $this->get(route('operations.sources.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('sources', fn ($sources): bool => $this->rowOf($sources, 'pracuj_pl')['pollingWindow'] === null)
            );
    }

    private function polls(PollSource $job, string $sourceCode): bool
    {
        return $job->sourceCode === $sourceCode;
    }
}

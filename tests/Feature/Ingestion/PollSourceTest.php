<?php

namespace Tests\Feature\Ingestion;

use App\Modules\Ingestion\Application\Contracts\DiscoveryCursorRepository;
use App\Modules\Ingestion\Application\Contracts\IngestionRunRepository;
use App\Modules\Ingestion\Application\Data\PollLimits;
use App\Modules\Ingestion\Application\Data\PollRequest;
use App\Modules\Ingestion\Application\RunSourcePoll;
use App\Modules\Ingestion\Application\StartIngestionRun;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\RunSlot;
use App\Modules\Ingestion\Domain\SourceNotPollable;
use App\Modules\Ingestion\Infrastructure\Jobs\PollSource;
use App\Modules\Ingestion\Infrastructure\Jobs\QueuePollDispatcher;
use App\Modules\Ingestion\Infrastructure\Models\IngestionErrorRecord;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Listings\Infrastructure\Models\ListingObservation;
use App\Modules\Sources\Application\Contracts\SourceHttpClientFactory;
use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Application\Data\DiscoveryCursor;
use App\Modules\Sources\Application\Data\DiscoveryPage;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Application\SourceAdapterRegistry;
use App\Modules\Sources\Domain\DenialReason;
use App\Modules\Sources\Domain\Failure\AccessBlocked;
use App\Modules\Sources\Domain\Failure\InvalidDomainData;
use App\Modules\Sources\Domain\Failure\PolicyBlocked;
use App\Modules\Sources\Domain\Failure\RateLimited;
use App\Modules\Sources\Domain\Failure\RetryableTransport;
use App\Modules\Sources\Domain\PollingWindow;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Infrastructure\Adapters\Fake\FakeListingFixtures;
use App\Modules\Sources\Infrastructure\Adapters\Fake\FakeSourceAdapter;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Shared\Clock\Clock;
use App\Shared\Http\HostResolver;
use App\Shared\Observability\CorrelationId;
use App\Shared\Observability\LogContext;
use Database\Seeders\SourceSeeder;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\CapturesLogs;
use Tests\Support\FakeHostResolver;
use Tests\Support\FrozenClock;
use Tests\Support\PolicyFixtures;
use Tests\Support\ScriptedSourceAdapter;
use Tests\Support\ScriptedSourceAdapterFactory;
use Tests\Support\StubQueueJob;
use Tests\TestCase;

class PollSourceTest extends TestCase
{
    use CapturesLogs, RefreshDatabase;

    private const CORRELATION = '3f2504e0-4f89-41d3-9a0c-0305e82c3301';

    private const REAL_BOARDS = ['no_fluff_jobs', 'just_join_it', 'the_protocol', 'bulldogjob', 'pracuj_pl'];

    private ?ScriptedSourceAdapterFactory $adapterFactory = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(Clock::class, new FrozenClock('2026-12-11 12:00:00'));
        $this->app->make(SourceSeeder::class)->setContainer($this->app)();
    }

    private function slot(string $token = 'slot-0001-aaaa'): string
    {
        return RunSlot::manual($token)->value;
    }

    private function pollJob(string $code = 'fake_source', ?string $slot = null): PollSource
    {
        return new PollSource($code, $slot ?? $this->slot(), self::CORRELATION);
    }

    private function runJob(PollSource $job): void
    {
        $this->app->make(Dispatcher::class)->dispatchSync($job);
    }

    private function useAdapter(ScriptedSourceAdapter $adapter): void
    {
        $this->app->singleton(
            SourceAdapterRegistry::class,
            fn ($app): SourceAdapterRegistry => new SourceAdapterRegistry(
                [FakeSourceAdapter::SOURCE_CODE => new ScriptedSourceAdapterFactory($adapter)],
                $app->make(SourceHttpClientFactory::class),
            ),
        );
    }

    private function scriptedAdapter(?\Closure $onDiscover = null, ?\Closure $beforeFetch = null, ?int $maxPages = null): ScriptedSourceAdapter
    {
        $adapter = new ScriptedSourceAdapter(new FakeSourceAdapter($this->app->make(Clock::class)), $onDiscover, $beforeFetch, $maxPages);
        $this->useAdapter($adapter);

        return $adapter;
    }

    private function pollRequest(): PollRequest
    {
        return new PollRequest('fake_source', RunSlot::manual('slot-0001-aaaa'), CorrelationId::fromString(self::CORRELATION));
    }

    /**
     * Like scriptedAdapter(), but keeps the factory in $adapterFactory so the
     * test can reach the counted HTTP client that the run hands to the adapter.
     */
    private function scriptedAdapterWithFactory(\Closure $onDiscover, ?int $maxPages = null): void
    {
        $adapter = new ScriptedSourceAdapter(new FakeSourceAdapter($this->app->make(Clock::class)), $onDiscover, maxPages: $maxPages);
        $this->adapterFactory = new ScriptedSourceAdapterFactory($adapter);
        $factory = $this->adapterFactory;

        $this->app->singleton(
            SourceAdapterRegistry::class,
            fn ($app): SourceAdapterRegistry => new SourceAdapterRegistry(
                [FakeSourceAdapter::SOURCE_CODE => $factory],
                $app->make(SourceHttpClientFactory::class),
            ),
        );
    }

    private function onlyRun(): IngestionRunRecord
    {
        return IngestionRunRecord::query()->sole();
    }

    private function startFakeSourceRun(): void
    {
        $identity = $this->app->make(SourceRepository::class)->identityOf('fake_source');
        $policy = $this->app->make(GetEffectivePolicy::class)('fake_source');

        $this->assertNotNull($identity);
        $this->assertNotNull($policy);

        $this->app->make(StartIngestionRun::class)(
            $identity,
            $policy,
            RunSlot::fromValue($this->slot()),
            CorrelationId::fromString(self::CORRELATION),
        );
    }

    public function test_the_fake_source_run_succeeds_with_counts_from_the_fixture_and_no_http_request(): void
    {
        Http::fake();

        $this->runJob($this->pollJob());

        Http::assertNothingSent();

        $run = $this->onlyRun();
        $fixtureCount = count(FakeListingFixtures::discoverableIds());

        $this->assertSame(IngestionRunStatus::Succeeded, $run->status);
        $this->assertSame($fixtureCount, $run->discovered_count);
        $this->assertSame(0, $run->requests_count, 'The fake adapter makes no request.');
        $this->assertSame($fixtureCount, $run->created_count, 'The fake source is inline: every listing is committed.');
        $this->assertSame(0, $run->changed_count);
        $this->assertSame(0, $run->unchanged_count);
        $this->assertSame(0, $run->missing_count);
        $this->assertSame(0, $run->error_count);
        $this->assertSame(FakeSourceAdapter::ADAPTER_VERSION, $run->adapter_version);
        $this->assertSame(self::CORRELATION, $run->correlation_id);
        $this->assertSame('source:fake_source:'.$this->slot(), $run->idempotency_key);
        $this->assertNotNull($run->started_at);
        $this->assertNotNull($run->finished_at);
        $this->assertSame($fixtureCount, $run->metrics['normalized']);
        $this->assertSame($fixtureCount, $run->metrics['fetched']);
        $this->assertSame(1, $run->metrics['pages']);
        $this->assertSame('healthy', Source::query()->where('code', 'fake_source')->sole()->health_status);
        $this->assertSame(
            Source::query()->where('code', 'fake_source')->sole()->policies()->whereNull('effective_to')->sole()->id,
            $run->source_policy_id,
        );
    }

    public function test_the_dispatcher_queues_a_job_with_identifiers_only_on_the_poll_queue(): void
    {
        Queue::fake();

        (new QueuePollDispatcher)->dispatch(new PollRequest('fake_source', RunSlot::manual('slot-0001-aaaa'), CorrelationId::fromString(self::CORRELATION)));

        Queue::assertPushedOn('poll', PollSource::class, fn (PollSource $job): bool => $job->sourceCode === 'fake_source'
            && $job->slot === 'manual:slot-0001-aaaa'
            && $job->correlationId === self::CORRELATION
            && $job->correlationId()->value === self::CORRELATION);
        $this->assertSame(0, IngestionRunRecord::query()->count(), 'Queueing alone must not create a run.');
    }

    public function test_the_job_is_unique_per_source_with_the_documented_limits(): void
    {
        $job = $this->pollJob();

        $this->assertSame('fake_source', $job->uniqueId());
        $this->assertSame(['poll', 'source:fake_source'], $job->tags());
        $this->assertSame(3, PollSource::TRIES);
        $this->assertSame('poll', $job->queue);

        $backoff = $job->backoff();
        $this->assertCount(3, $backoff);
        $this->assertGreaterThanOrEqual(30, $backoff[0]);
        $this->assertLessThanOrEqual(37, $backoff[0]);
        $this->assertGreaterThanOrEqual(300, $backoff[2]);

        $reflection = new \ReflectionClass(PollSource::class);
        $this->assertSame([], $reflection->getAttributes(Tries::class), 'Throttle releases must not use up a queue attempt cap.');
        $this->assertSame(3, $reflection->getAttributes(MaxExceptions::class)[0]->newInstance()->maxExceptions);
        $this->assertEqualsWithDelta(now()->addSeconds(PollSource::MAX_WAIT_SECONDS)->getTimestamp(), $job->retryUntil()->getTimestamp(), 1);
        $this->assertLessThan(1800, PollSource::MAX_WAIT_SECONDS, 'A waiting run must not outlive its unique lock.');
        $this->assertSame(60, $reflection->getAttributes(Timeout::class)[0]->newInstance()->timeout);
        $this->assertSame(1800, $reflection->getAttributes(UniqueFor::class)[0]->newInstance()->uniqueFor);
        $this->assertInstanceOf(ShouldQueueAfterCommit::class, $job);
    }

    private function giveFakeSourceWorkingHours(): void
    {
        $policy = $this->app->make(GetEffectivePolicy::class)('fake_source');
        $this->assertNotNull($policy);

        $this->app->make(PublishSourcePolicyVersion::class)('fake_source', $policy->terms->withPollingWindow(PollingWindow::workingHours()));
    }

    public function test_a_queued_job_that_starts_outside_the_polling_window_ends_cancelled_without_a_request_or_an_error(): void
    {
        Http::fake();
        $this->captureLogs();
        $adapter = $this->scriptedAdapter();
        $this->giveFakeSourceWorkingHours();
        $this->app->instance(Clock::class, new FrozenClock('2026-12-11 17:00:00'));
        $stub = new StubQueueJob($this->app, 'job-1', 'poll', 1);

        $job = $this->pollJob();
        $job->setJob($stub);
        $job->handle($this->app->make(RunSourcePoll::class));

        Http::assertNothingSent();
        $run = $this->onlyRun();
        $this->assertSame(IngestionRunStatus::Cancelled, $run->status);
        $this->assertSame(0, $run->requests_count);
        $this->assertSame(0, $run->error_count);
        $this->assertSame(0, IngestionErrorRecord::query()->count());
        $this->assertSame('outside_polling_window', $run->metrics['reason'] ?? null);
        $this->assertSame(0, $adapter->discoverCalls, 'A closed window must never reach the adapter.');
        $this->assertFalse($stub->isReleased(), 'A deferral is not retried inside the job.');
        $this->assertSame('unknown', Source::query()->where('code', 'fake_source')->sole()->health_status);
        $this->assertNull($run->retry_not_before);
        $this->assertCount(1, $this->capturedRecords('ingestion.run.deferred'));
    }

    public function test_a_window_that_closes_during_the_run_cancels_it_without_an_error_or_a_health_change(): void
    {
        $this->giveFakeSourceWorkingHours();
        $adapter = $this->scriptedAdapter(onDiscover: fn () => throw new PolicyBlocked(
            DenialReason::OutsidePollingWindow,
            'The source is only polled Mon-Fri 08:00-18:00 Europe/Warsaw.',
            'fake_source',
            50400,
        ));
        $stub = new StubQueueJob($this->app, 'job-1', 'poll', 1);

        $job = $this->pollJob();
        $job->setJob($stub);
        $job->handle($this->app->make(RunSourcePoll::class));

        $run = $this->onlyRun();
        $this->assertSame(IngestionRunStatus::Cancelled, $run->status);
        $this->assertSame(1, $adapter->discoverCalls);
        $this->assertSame(0, IngestionErrorRecord::query()->count());
        $this->assertFalse($stub->isReleased());
        $this->assertNull($run->retry_not_before);
        $this->assertSame('unknown', Source::query()->where('code', 'fake_source')->sole()->health_status);
    }

    public function test_a_run_inside_the_polling_window_succeeds_as_before(): void
    {
        $this->giveFakeSourceWorkingHours();
        $this->scriptedAdapter();

        $this->runJob($this->pollJob());

        $this->assertSame(IngestionRunStatus::Succeeded, $this->onlyRun()->status);
    }

    public function test_a_disabled_source_is_cancelled_without_any_request(): void
    {
        Http::fake();
        $adapter = $this->scriptedAdapter();
        $this->app->make(SetSourceEnabled::class)('fake_source', false);

        $this->runJob($this->pollJob());

        Http::assertNothingSent();
        $run = $this->onlyRun();
        $this->assertSame(IngestionRunStatus::Cancelled, $run->status);
        $this->assertSame(0, $run->requests_count);
        $this->assertSame(0, $adapter->discoverCalls, 'A disabled source must never reach its adapter.');
        $this->assertSame(1, $run->error_count);
        $this->assertSame(DenialReason::SourceDisabled->value, IngestionErrorRecord::query()->sole()->code);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function realBoards(): array
    {
        return array_combine(self::REAL_BOARDS, array_map(fn (string $code): array => [$code], self::REAL_BOARDS));
    }

    #[DataProvider('realBoards')]
    public function test_a_board_under_review_is_blocked_without_any_request(string $code): void
    {
        Http::fake();

        $this->runJob($this->pollJob($code));

        Http::assertNothingSent();
        $run = $this->onlyRun();
        $this->assertContains($run->status, [IngestionRunStatus::Cancelled, IngestionRunStatus::Blocked]);
        $this->assertSame(0, $run->requests_count);
        $this->assertSame(0, $run->discovered_count);
        $this->assertNull($run->started_at, 'A refused run never starts.');
        $this->assertSame(1, $run->error_count);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unapprovedBoards(): array
    {
        $boards = ['pracuj_pl'];

        return array_combine($boards, array_map(fn (string $code): array => [$code], $boards));
    }

    #[DataProvider('unapprovedBoards')]
    public function test_an_enabled_board_that_is_not_approved_is_blocked_by_policy_status(string $code): void
    {
        Http::fake();
        $this->app->make(PublishSourcePolicyVersion::class)(
            $code,
            PolicyFixtures::terms(
                status: SourcePolicyStatus::Reviewing,
                automatedAccess: false,
                allowedHosts: ['www.pracuj.pl'],
            ),
        );
        Source::query()->where('code', $code)->update(['enabled' => true]);

        $this->runJob($this->pollJob($code));

        Http::assertNothingSent();
        $run = $this->onlyRun();
        $this->assertSame(IngestionRunStatus::Blocked, $run->status);
        $this->assertSame(DenialReason::StatusNotApproved->value, IngestionErrorRecord::query()->sole()->code);
        $this->assertSame('policy_blocked', IngestionErrorRecord::query()->sole()->failure_category);
    }

    public function test_an_expired_policy_review_blocks_the_run(): void
    {
        $this->app->instance(Clock::class, new FrozenClock('2100-01-02 00:00:00'));
        $this->scriptedAdapter();

        $this->runJob($this->pollJob());

        $this->assertSame(IngestionRunStatus::Blocked, $this->onlyRun()->status);
        $this->assertSame(DenialReason::ReviewExpired->value, IngestionErrorRecord::query()->sole()->code);
    }

    public function test_an_enabled_approved_source_without_an_adapter_is_blocked(): void
    {
        $this->app->singleton(
            SourceAdapterRegistry::class,
            fn ($app): SourceAdapterRegistry => new SourceAdapterRegistry([], $app->make(SourceHttpClientFactory::class)),
        );

        $this->runJob($this->pollJob());

        $this->assertSame(IngestionRunStatus::Blocked, $this->onlyRun()->status);
        $this->assertSame('no_adapter_registered', IngestionErrorRecord::query()->sole()->code);
    }

    public function test_an_unknown_source_has_no_run_and_raises_a_domain_error(): void
    {
        $this->expectException(SourceNotPollable::class);

        try {
            $this->runJob($this->pollJob('does_not_exist'));
        } finally {
            $this->assertSame(0, IngestionRunRecord::query()->count());
        }
    }

    public function test_a_url_the_policy_forbids_blocks_the_run_and_makes_the_source_back_off(): void
    {
        $this->scriptedAdapter(onDiscover: fn () => throw new PolicyBlocked(DenialReason::PathNotAllowed, 'The path is not on the allowlist.', 'fake_source'));
        $stub = new StubQueueJob($this->app, 'job-1', 'poll', 1);

        $job = $this->pollJob();
        $job->setJob($stub);
        $job->handle($this->app->make(RunSourcePoll::class));

        $this->assertSame(IngestionRunStatus::Blocked, $this->onlyRun()->status);
        $this->assertFalse($stub->isReleased());
        $source = Source::query()->where('code', 'fake_source')->sole();
        $this->assertSame('open', $source->circuit_state->value, 'A blocked run is a pause with a probe, never a hold until the admin acts.');
        $this->assertSame('consecutive_failed_runs', $source->circuit_reason);
        $this->assertSame(900, $source->circuit_cooldown_seconds);
    }

    public function test_an_access_block_stops_the_run_marks_an_incident_and_is_never_retried(): void
    {
        $adapter = $this->scriptedAdapter(onDiscover: fn () => throw new AccessBlocked('The source answered 403.', 'fake_source', 'http_403'));
        $stub = new StubQueueJob($this->app, 'job-1', 'poll', 1);

        $job = $this->pollJob();
        $job->setJob($stub);
        $job->handle($this->app->make(RunSourcePoll::class));

        $run = $this->onlyRun();
        $this->assertSame(IngestionRunStatus::Blocked, $run->status);
        $this->assertFalse($stub->isReleased(), 'An access block must not be retried.');
        $this->assertSame(1, $adapter->discoverCalls);
        $this->assertSame('incident', Source::query()->where('code', 'fake_source')->sole()->health_status);

        $error = IngestionErrorRecord::query()->sole();
        $this->assertSame('access_blocked', $error->failure_category);
        $this->assertSame('http_403', $error->code);
        $this->assertFalse($error->retryable);
    }

    public function test_a_retryable_failure_is_retried_with_a_release_and_then_fails_with_a_classified_error(): void
    {
        $adapter = $this->scriptedAdapter(onDiscover: fn () => throw new RetryableTransport('The source timed out.', 'fake_source', 'timeout'));

        foreach ([1, 2] as $attempt) {
            $stub = new StubQueueJob($this->app, 'job-'.$attempt, 'poll', $attempt);
            $job = $this->pollJob();
            $job->setJob($stub);
            $job->handle($this->app->make(RunSourcePoll::class));

            $this->assertTrue($stub->isReleased(), "Attempt {$attempt} must be released for a retry.");
            $this->assertSame(IngestionRunStatus::Queued, $this->onlyRun()->status);
        }

        $finalStub = new StubQueueJob($this->app, 'job-3', 'poll', PollSource::TRIES);
        $finalJob = $this->pollJob();
        $finalJob->setJob($finalStub);
        $finalJob->handle($this->app->make(RunSourcePoll::class));

        $run = $this->onlyRun();
        $this->assertFalse($finalStub->isReleased(), 'The last attempt must not be released.');
        $this->assertSame(IngestionRunStatus::Failed, $run->status);
        $this->assertSame(3, $adapter->discoverCalls);
        $this->assertSame(3, $run->error_count);
        $this->assertSame('degraded', Source::query()->where('code', 'fake_source')->sole()->health_status);

        $errors = IngestionErrorRecord::query()->get();
        $this->assertCount(3, $errors);
        $this->assertSame(['retryable_transport'], $errors->pluck('failure_category')->unique()->values()->all());
        $this->assertSame(['timeout'], $errors->pluck('code')->unique()->values()->all());
        $this->assertTrue($errors->every(fn (IngestionErrorRecord $error): bool => $error->retryable));
    }

    public function test_a_rate_limit_hint_sets_the_release_delay(): void
    {
        $this->scriptedAdapter(onDiscover: fn () => throw new RateLimited('Slow down.', 'fake_source', 120));

        $outcome = $this->app->make(RunSourcePoll::class)(
            new PollRequest('fake_source', RunSlot::manual('slot-0001-aaaa'), CorrelationId::fromString(self::CORRELATION)),
            1,
            3,
        );

        $this->assertTrue($outcome->retry);
        $this->assertSame(120, $outcome->retryAfterSeconds);
    }

    public function test_a_retry_after_of_zero_is_raised_to_the_minimum_delay(): void
    {
        $this->scriptedAdapter(onDiscover: fn () => throw new RateLimited('Slow down.', 'fake_source', 0));

        $outcome = $this->app->make(RunSourcePoll::class)($this->pollRequest(), 1, 3);

        $this->assertTrue($outcome->retry);
        $this->assertSame(5, $outcome->retryAfterSeconds);
    }

    public function test_a_retry_in_the_queue_holds_the_scheduler_until_the_hint_has_passed(): void
    {
        $this->scriptedAdapter(onDiscover: fn () => throw new RateLimited('Slow down.', 'fake_source', 120));

        $this->app->make(RunSourcePoll::class)($this->pollRequest(), 1, 3);

        $run = $this->onlyRun();
        $this->assertSame(IngestionRunStatus::Queued, $run->status);
        $this->assertSame(strtotime('2026-12-11 12:02:00 UTC'), $run->retry_not_before?->getTimestamp());
    }

    public function test_a_retry_after_longer_than_a_job_may_wait_fails_the_run_and_holds_the_scheduler(): void
    {
        $this->scriptedAdapter(onDiscover: fn () => throw new RateLimited('Come back later.', 'fake_source', 3600));

        $outcome = $this->app->make(RunSourcePoll::class)($this->pollRequest(), 1, 3);

        $this->assertFalse($outcome->retry, 'A job must not wait longer than its unique lock.');
        $run = $this->onlyRun();
        $this->assertSame(IngestionRunStatus::Failed, $run->status);
        $this->assertSame(strtotime('2026-12-11 13:00:00 UTC'), $run->retry_not_before?->getTimestamp());
        $this->assertSame('degraded', Source::query()->where('code', 'fake_source')->sole()->health_status);
    }

    public function test_a_rate_limit_on_the_last_attempt_still_holds_the_scheduler(): void
    {
        $this->scriptedAdapter(onDiscover: fn () => throw new RateLimited('Slow down.', 'fake_source', 90));

        $outcome = $this->app->make(RunSourcePoll::class)($this->pollRequest(), 3, 3);

        $this->assertFalse($outcome->retry);
        $run = $this->onlyRun();
        $this->assertSame(IngestionRunStatus::Failed, $run->status);
        $this->assertSame(strtotime('2026-12-11 12:01:30 UTC'), $run->retry_not_before?->getTimestamp());
    }

    /**
     * Every real board allows 2 requests a minute, and most read more than six
     * discovery pages a run. Waiting for our own rate limit is not a failure of
     * the source: it must not use up the job's attempts, record errors or
     * degrade the source.
     */
    public function test_a_long_discovery_under_the_policy_rate_limit_is_not_failed_by_its_own_throttle(): void
    {
        Http::fake(['fake-source.test/*' => Http::response('ok', 200, ['Content-Type' => 'text/plain'])]);
        $this->app->instance(HostResolver::class, new FakeHostResolver);
        $this->app->make(PublishSourcePolicyVersion::class)('fake_source', PolicyFixtures::terms(requestsPerMinute: 2));
        $policy = $this->app->make(GetEffectivePolicy::class)('fake_source');
        $this->assertNotNull($policy);
        $firstPage = (new FakeSourceAdapter($this->app->make(Clock::class)))->discover(DiscoveryCursor::initial(), $policy);
        $pages = 7;

        $this->scriptedAdapterWithFactory(function (DiscoveryCursor $cursor) use ($pages, $firstPage): DiscoveryPage {
            $page = $cursor->pagesFetched + 1;
            $this->adapterFactory?->client?->get('https://fake-source.test/jobs/page-'.$page);

            return new DiscoveryPage(
                $page === 1 ? $firstPage->references : [],
                $page < $pages ? new DiscoveryCursor('page-'.($page + 1), $page) : null,
            );
        }, maxPages: 10);

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $stub = new StubQueueJob($this->app, 'job-'.$attempt, 'poll', $attempt);
            $job = $this->pollJob();
            $job->setJob($stub);
            $job->handle($this->app->make(RunSourcePoll::class));

            if (! $stub->isReleased()) {
                break;
            }

            $this->travel(61)->seconds();
        }

        $run = $this->onlyRun();
        Http::assertSentCount($pages);
        $this->assertSame(IngestionRunStatus::Succeeded, $run->status, 'Our own throttle must not fail the run.');
        $this->assertSame(0, IngestionErrorRecord::query()->where('code', DenialReason::RateLimited->value)->count(), 'A throttle pause is not an error.');
        $this->assertNotSame('degraded', Source::query()->where('code', 'fake_source')->sole()->health_status);
    }

    /**
     * Deliveries that only waited for the throttle are left out of the count,
     * so a real failure afterwards still gets its full set of attempts.
     */
    public function test_a_retryable_failure_after_throttle_waits_still_gets_every_attempt(): void
    {
        $deferrals = 4;
        $this->scriptedAdapter(onDiscover: fn () => throw new RetryableTransport('The source timed out.', 'fake_source', 'timeout'));
        $poll = $this->app->make(RunSourcePoll::class);

        $first = $poll($this->pollRequest(), 1, PollSource::TRIES);
        $this->assertTrue($first->retry);
        $this->app->make(IngestionRunRepository::class)->mergeMetrics($first->runId, [RunSourcePoll::METRIC_THROTTLE_DEFERRALS => $deferrals]);

        $second = $poll($this->pollRequest(), 2 + $deferrals, PollSource::TRIES);

        $this->assertTrue($second->retry, 'The second counted attempt must still be retried.');
        $this->assertFalse($second->deferred);
        $this->assertSame(2, $second->attempt);
        $this->assertSame(IngestionRunStatus::Queued, $this->onlyRun()->status);
    }

    public function test_the_request_count_survives_an_unexpected_exception(): void
    {
        Http::fake(['fake-source.test/*' => Http::response('ok', 200, ['Content-Type' => 'text/plain'])]);
        $this->app->instance(HostResolver::class, new FakeHostResolver);
        $this->scriptedAdapterWithFactory(function (): never {
            $this->adapterFactory?->client?->get('https://fake-source.test/jobs/1');

            throw new RuntimeException('The adapter crashed.');
        });

        try {
            $this->runJob($this->pollJob());
            $this->fail('The exception must reach the queue.');
        } catch (RuntimeException $exception) {
            $this->assertSame('The adapter crashed.', $exception->getMessage());
        }

        $run = $this->onlyRun();
        $this->assertSame(1, $run->requests_count, 'A request that was sent must stay on the run record.');
        $this->assertSame(IngestionRunStatus::Failed, $run->status, 'The queue failure handler ends the run.');
        Http::assertSentCount(1);
    }

    public function test_a_duplicate_delivery_after_completion_is_a_no_op(): void
    {
        $adapter = $this->scriptedAdapter();

        $this->runJob($this->pollJob());
        $this->runJob($this->pollJob());

        $this->assertSame(1, IngestionRunRecord::query()->count());
        $this->assertSame(1, $adapter->discoverCalls, 'The second delivery must not run the adapter again.');
        $this->assertSame(IngestionRunStatus::Succeeded, $this->onlyRun()->status);
    }

    public function test_the_service_reports_a_duplicate_outcome(): void
    {
        $this->scriptedAdapter();
        $request = new PollRequest('fake_source', RunSlot::manual('slot-0001-aaaa'), CorrelationId::fromString(self::CORRELATION));

        $first = $this->app->make(RunSourcePoll::class)($request, 1, 3);
        $second = $this->app->make(RunSourcePoll::class)($request, 1, 3);

        $this->assertFalse($first->duplicate);
        $this->assertTrue($second->duplicate);
        $this->assertSame($first->runId, $second->runId);
    }

    public function test_a_run_that_crashed_after_discovery_finished_is_completed_without_discovering_again(): void
    {
        $adapter = $this->scriptedAdapter();
        $this->runJob($this->pollJob());
        IngestionRunRecord::query()->update(['status' => 'running', 'finished_at' => null, 'created_count' => 0, 'discovered_count' => 0]);

        $this->runJob($this->pollJob());

        $run = $this->onlyRun();
        $this->assertSame(1, $adapter->discoverCalls, 'The stored cursor says this run already finished discovery.');
        $this->assertSame(IngestionRunStatus::Succeeded, $run->status);
        $this->assertSame(3, $run->created_count, 'The tallies come back from the cursor.');
        $this->assertSame(3, $run->discovered_count);
        $this->assertSame(3, ListingObservation::query()->count());
    }

    public function test_an_invalid_listing_is_recorded_and_the_run_ends_partial(): void
    {
        $adapter = $this->scriptedAdapter(onDiscover: fn () => new DiscoveryPage([
            new ListingReference('fake_source', 'fake-001', FakeListingFixtures::urlFor('fake-001')),
            new ListingReference('fake_source', 'fake-invalid', FakeListingFixtures::urlFor('fake-invalid')),
        ], null));

        $this->runJob($this->pollJob());

        $run = $this->onlyRun();
        $this->assertSame(IngestionRunStatus::Partial, $run->status);
        $this->assertSame(2, $run->discovered_count);
        $this->assertSame(1, $run->metrics['normalized']);
        $this->assertSame(1, $run->metrics['invalid']);
        $this->assertSame(2, $adapter->fetchCalls);
        $this->assertSame('degraded', Source::query()->where('code', 'fake_source')->sole()->health_status);

        $error = IngestionErrorRecord::query()->sole();
        $this->assertSame('invalid_domain_data', $error->failure_category);
        $this->assertSame('fake-invalid', $error->listing_reference);
        $this->assertFalse($error->retryable);
    }

    public function test_a_run_where_no_listing_is_valid_fails(): void
    {
        $this->scriptedAdapter(onDiscover: fn () => new DiscoveryPage([
            new ListingReference('fake_source', 'fake-invalid', FakeListingFixtures::urlFor('fake-invalid')),
        ], null));

        $this->runJob($this->pollJob());

        $this->assertSame(IngestionRunStatus::Failed, $this->onlyRun()->status);
    }

    public function test_a_failure_while_fetching_one_listing_is_classified_for_the_whole_run(): void
    {
        $this->scriptedAdapter(beforeFetch: function ($reference, int $call): void {
            if ($call === 2) {
                throw new RetryableTransport('Connection reset.', 'fake_source', 'connection_error');
            }
        });
        $stub = new StubQueueJob($this->app, 'job-1', 'poll', 1);
        $job = $this->pollJob();
        $job->setJob($stub);

        $job->handle($this->app->make(RunSourcePoll::class));

        $this->assertTrue($stub->isReleased());
        $this->assertSame(IngestionRunStatus::Queued, $this->onlyRun()->status);
    }

    public function test_the_run_is_bounded_by_the_listing_limit_between_pages(): void
    {
        $this->app->instance(PollLimits::class, new PollLimits(maxDiscoveryPages: 5, maxListingsPerRun: 2));
        $adapter = $this->scriptedAdapter(onDiscover: fn ($cursor, int $call) => new DiscoveryPage(
            [
                new ListingReference('fake_source', 'fake-001', FakeListingFixtures::urlFor('fake-001')),
                new ListingReference('fake_source', 'fake-002', FakeListingFixtures::urlFor('fake-002')),
            ],
            $cursor->advancedTo('page-'.$call),
        ), maxPages: 5);

        $this->runJob($this->pollJob());

        $run = $this->onlyRun();
        $this->assertSame(1, $adapter->discoverCalls, 'A page is never split: the limit is checked before the next page.');
        $this->assertSame(2, $adapter->fetchCalls);
        $this->assertTrue($run->metrics['truncated']);
        $this->assertFalse($run->metrics['discovery_complete']);
        $this->assertSame(IngestionRunStatus::Succeeded, $run->status);
        $this->assertSame('page-1', $this->app->make(DiscoveryCursorRepository::class)->find($run->source_id)->position, 'The cursor stays for the next run.');
    }

    public function test_discovery_is_bounded_by_the_page_limit(): void
    {
        $adapter = $this->scriptedAdapter(onDiscover: fn ($cursor, int $call) => new DiscoveryPage([], $cursor->advancedTo('next-'.$call)), maxPages: 2);

        $this->runJob($this->pollJob());

        $this->assertSame(2, $adapter->discoverCalls);
        $this->assertTrue($this->onlyRun()->metrics['truncated']);
    }

    public function test_the_failed_handler_fails_an_unfinished_run_and_keeps_a_finished_one(): void
    {
        $this->scriptedAdapter();
        $job = $this->pollJob();

        $job->failed(new RuntimeException('boom with password=hunter2'));
        $this->assertSame(0, IngestionRunRecord::query()->count(), 'Without a run there is nothing to fail.');

        $this->startFakeSourceRun();

        $job->failed(new RuntimeException('boom with password=hunter2'));

        $run = $this->onlyRun();
        $this->assertSame(IngestionRunStatus::Failed, $run->status);
        $error = IngestionErrorRecord::query()->sole();
        $this->assertSame('unexpected', $error->failure_category);
        $this->assertStringNotContainsString('hunter2', $error->message);
        $this->assertSame('degraded', Source::query()->where('code', 'fake_source')->sole()->health_status);

        $job->failed(new RuntimeException('again'));
        $this->assertSame(1, IngestionErrorRecord::query()->count(), 'A final run is never touched again.');
    }

    public function test_the_failed_handler_records_a_classified_source_failure(): void
    {
        $this->startFakeSourceRun();

        $this->pollJob()->failed(new InvalidDomainData('Bad data.', 'fake_source', 'bad'));

        $this->assertSame('invalid_domain_data', IngestionErrorRecord::query()->sole()->failure_category);
    }

    public function test_run_context_reaches_the_structured_log_lines(): void
    {
        $this->captureLogs();
        $this->scriptedAdapter();

        $this->runJob($this->pollJob());

        $run = $this->onlyRun();
        $finished = $this->capturedRecords('ingestion.run.finished');

        $this->assertCount(1, $finished);
        $context = $finished[0]->context;
        $this->assertSame(self::CORRELATION, $context['correlation_id']);
        $this->assertSame('fake_source', $context['source_code']);
        $this->assertSame($run->id, $context['ingestion_run_id']);
        $this->assertSame(FakeSourceAdapter::ADAPTER_VERSION, $context['adapter_version']);
        $this->assertSame(1, $context['source_policy_version']);
        $this->assertSame('succeeded', $context['status']);
        $this->assertArrayNotHasKey('description', $context);
        $this->assertSame([], $this->app->make(LogContext::class)->all(), 'The job must restore the previous context.');
    }
}

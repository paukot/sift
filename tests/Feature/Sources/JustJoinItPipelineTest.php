<?php

namespace Tests\Feature\Sources;

use App\Modules\Ingestion\Application\Data\FetchRequest;
use App\Modules\Ingestion\Application\Data\PollRequest;
use App\Modules\Ingestion\Application\FetchListingDetail;
use App\Modules\Ingestion\Application\RunSourcePoll;
use App\Modules\Ingestion\Domain\FetchTaskOutcome;
use App\Modules\Ingestion\Domain\FetchTaskState;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\QuarantineStatus;
use App\Modules\Ingestion\Domain\RunSlot;
use App\Modules\Ingestion\Infrastructure\Models\FetchTaskRecord;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Ingestion\Infrastructure\Models\QuarantinedRecord;
use App\Modules\Ingestion\Infrastructure\Models\RawSourceRecord;
use App\Modules\Listings\Domain\ChangeMateriality;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Infrastructure\Models\ListingChangeEvent;
use App\Modules\Listings\Infrastructure\Models\ListingObservation;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Domain\CircuitState;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use App\Shared\Http\HostResolver;
use App\Shared\Observability\CorrelationId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\FakeHostResolver;
use Tests\Support\FrozenClock;
use Tests\Support\OperatesSources;
use Tests\Support\RunsArtisanCommands;
use Tests\TestCase;

/**
 * Full Just Join IT ingestion slice against faked HTTP responses: discovery
 * cursor persistence, in-scope filtering, detail fetch normalization,
 * idempotency, change snapshots, quarantine, circuit opening on block,
 * failure safety, and missing-across-runs lifecycle progression.
 */
class JustJoinItPipelineTest extends TestCase
{
    use OperatesSources, RefreshDatabase, RunsArtisanCommands;

    private const CORRELATION = '3f2504e0-4f89-41d3-9a0c-0305e82c3301';

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = $this->freezeClockAt('2026-12-11 10:00:00');
        $this->app->instance(HostResolver::class, new FakeHostResolver);
        $this->seedSources();
        $this->command('taxonomy:sync')->assertSuccessful();
        $this->app->make(SetSourceEnabled::class)('just_join_it', true);
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/Sources/just_join_it/'.$name));
    }

    private function allowHighRateForMultiRunTest(int $rpm = 60): void
    {
        $base = $this->app->make(GetEffectivePolicy::class)('just_join_it')?->terms;
        $this->assertNotNull($base);

        $this->app->make(PublishSourcePolicyVersion::class)('just_join_it', new SourcePolicyTerms(
            status: $base->status,
            acquisitionMethod: $base->acquisitionMethod,
            permissions: $base->permissions,
            allowedHosts: $base->allowedHosts,
            allowedPaths: $base->allowedPaths,
            forbiddenPaths: $base->forbiddenPaths,
            robotsSignals: $base->robotsSignals,
            requestsPerMinute: $rpm,
            maxConcurrency: $base->maxConcurrency,
            rawBodyRetentionDays: $base->rawBodyRetentionDays,
            normalizedHistoryRetentionDays: $base->normalizedHistoryRetentionDays,
            linkBackRequired: $base->linkBackRequired,
            showSourceName: $base->showSourceName,
            robotsReviewedAt: $base->robotsReviewedAt,
            termsReviewedAt: $base->termsReviewedAt,
            nextReviewAt: $base->nextReviewAt,
            reviewer: $base->reviewer,
            decisionNotes: $base->decisionNotes,
            pollingWindow: $base->pollingWindow,
        ));
    }

    /**
     * @param  list<string>  $fetchFirst  external ids whose tasks run before the others (tasks of one run share a created_at)
     */
    private function pollAndDrain(string $slotToken, array $fetchFirst = []): IngestionRunRecord
    {
        Queue::fake();

        $runPoll = $this->app->make(RunSourcePoll::class);
        $outcome = $runPoll(
            new PollRequest('just_join_it', RunSlot::manual($slotToken), CorrelationId::fromString(self::CORRELATION)),
            1,
            3,
        );

        $fetchHandler = $this->app->make(FetchListingDetail::class);

        while (true) {
            $openTasks = FetchTaskRecord::query()
                ->where('ingestion_run_id', $outcome->runId)
                ->where('state', FetchTaskState::Pending)
                ->whereNotNull('activated_at')
                ->orderBy('created_at')
                ->get()
                ->sortBy(static fn (FetchTaskRecord $task): int => in_array($task->external_id, $fetchFirst, true) ? 0 : 1);

            if ($openTasks->isEmpty()) {
                break;
            }

            foreach ($openTasks as $task) {
                $notBefore = $task->not_before;

                if ($notBefore !== null && $notBefore->getTimestamp() > $this->clock->now()->getTimestamp()) {
                    $this->clock->travelTo($notBefore->toImmutable());
                }

                $result = $fetchHandler(new FetchRequest($task->id, $outcome->runId, self::CORRELATION));

                if ($result->release) {
                    $this->clock->travelTo($this->clock->now()->addSeconds($result->releaseAfterSeconds));
                }
            }
        }

        return IngestionRunRecord::query()->findOrFail($outcome->runId);
    }

    public function test_a_two_rpm_policy_resumes_cleanly_after_rate_limit_without_re_fetching_index(): void
    {
        // The seeded rate is 6 rpm since ADR 0011; the admin may lower it to 2 in Settings.
        $this->allowHighRateForMultiRunTest(2);

        Http::fake([
            'https://justjoin.it/sitemaps/active-jobs.xml' => Http::response('', 307, [
                'Location' => 'https://public.justjoin.com/justjoinit/sitemaps/active-jobs.xml',
            ]),
            'https://public.justjoin.com/justjoinit/sitemaps/active-jobs.xml' => Http::response(
                $this->fixture('sitemap-index.xml'),
                200,
                ['Content-Type' => 'application/xml'],
            ),
            'https://justjoin.it/sitemaps/active-jobs/part0.xml' => Http::response('', 307, [
                'Location' => 'https://public.justjoin.com/justjoinit/sitemaps/active-jobs/part0.xml',
            ]),
            'https://public.justjoin.com/justjoinit/sitemaps/active-jobs/part0.xml' => Http::response(
                $this->fixture('sitemap-part0.xml'),
                200,
                ['Content-Type' => 'application/xml'],
            ),
        ]);

        Queue::fake();
        $runPoll = $this->app->make(RunSourcePoll::class);
        $slot = RunSlot::manual('slot-2rpm-1');

        // Active-jobs index + 307 uses both 2 rpm tokens; part0 triggers RateLimited/PolicyBlocked retry cleanly.
        $firstAttempt = $runPoll(new PollRequest('just_join_it', $slot, CorrelationId::fromString(self::CORRELATION)), 1, 3);
        $this->assertSame(IngestionRunStatus::Queued, $firstAttempt->status);

        // Advance past the 1-minute rate window and resume same run: index is NOT fetched again.
        RateLimiter::clear('sources:rate:just_join_it');
        $this->clock->travelTo('2026-12-11 10:02:00');
        $secondAttempt = $runPoll(new PollRequest('just_join_it', $slot, CorrelationId::fromString(self::CORRELATION)), 2, 3);
        $this->assertSame(IngestionRunStatus::Running, $secondAttempt->status);

        Http::assertSentCount(4);
    }

    public function test_full_pipeline_creates_in_scope_listings_is_idempotent_captures_salary_changes_and_progresses_lifecycle(): void
    {
        $this->allowHighRateForMultiRunTest(60);

        $slugSalary = 'northwind-software-drupal-php-engineer-warszawa-php';
        $slugNoSalary = 'example-corp-react-developer-k-m--warszawa-javascript';
        $slugMulti = 'example-qa-senior-playwright-engineer-k-m--krakow-testing-38beb5a5';
        $slugBad = 'codex-labs-backend-php-developer-gdansk-php-caf9881e';

        $responses = [
            'https://justjoin.it/sitemaps/active-jobs.xml' => [307, '', ['Location' => 'https://public.justjoin.com/justjoinit/sitemaps/active-jobs.xml']],
            'https://public.justjoin.com/justjoinit/sitemaps/active-jobs.xml' => [200, $this->fixture('sitemap-index.xml'), ['Content-Type' => 'application/xml']],
            'https://justjoin.it/sitemaps/active-jobs/part0.xml' => [307, '', ['Location' => 'https://public.justjoin.com/justjoinit/sitemaps/active-jobs/part0.xml']],
            'https://public.justjoin.com/justjoinit/sitemaps/active-jobs/part0.xml' => [200, $this->fixture('sitemap-part0.xml'), ['Content-Type' => 'application/xml']],
            "https://justjoin.it/job-offer/{$slugSalary}" => [200, $this->fixture('offer-with-salary.html'), ['Content-Type' => 'text/html']],
            "https://justjoin.it/job-offer/{$slugNoSalary}" => [200, $this->fixture('offer-without-salary.html'), ['Content-Type' => 'text/html']],
            "https://justjoin.it/job-offer/{$slugMulti}" => [200, $this->fixture('offer-multi-contract.html'), ['Content-Type' => 'text/html']],
            "https://justjoin.it/job-offer/{$slugBad}" => [200, $this->fixture('offer-with-salary.html'), ['Content-Type' => 'text/html']],
        ];

        Http::fake(function (Request $req) use (&$responses) {
            [$status, $body, $headers] = $responses[$req->url()] ?? [404, '', []];

            return Http::response($body, $status, $headers);
        });

        // Run 1: creates 4 in-scope listings only (out-of-scope categories are skipped).
        $run1 = $this->pollAndDrain('slot-run-0001');
        $this->assertSame(IngestionRunStatus::Succeeded, $run1->status);
        $this->assertSame(4, SourceListing::query()->count());
        $this->assertSame(4, ListingSnapshot::query()->count());
        // Fetched offer pages are kept for debugging (ADR 0011: 7 days by default).
        $this->assertSame(4, RawSourceRecord::query()->count());

        $salaryListing = SourceListing::query()->where('external_id', $slugSalary)->firstOrFail();
        $snapshot1 = $salaryListing->snapshots()->latest('observed_at')->firstOrFail();
        // Allowed since ADR 0011: the description text is kept with its hash.
        $this->assertSame('Synthetic engineering role building web platforms in PHP and Drupal.', $snapshot1->description);
        $this->assertNotNull($snapshot1->description_hash);
        $this->assertSame(1, $snapshot1->salaryRanges()->count());
        $range1 = $snapshot1->salaryRanges()->firstOrFail();
        $this->assertSame(10000, $range1->amount_min_minor);
        $this->assertSame(12000, $range1->amount_max_minor);
        $this->assertSame('PLN', $range1->currency);
        $this->assertSame('hour', $range1->period->value);
        $this->assertSame('net', $range1->tax_basis->value);
        $this->assertTrue($range1->is_explicit);
        $this->assertGreaterThan(0, $snapshot1->terms()->count());

        // Run 2a (inside recheck_after_days=3): identical discovery -> zero detail fetches, zero new snapshots.
        $this->clock->travelTo('2026-12-14 09:00:00');
        $run2a = $this->pollAndDrain('slot-run-0002');
        $this->assertSame(IngestionRunStatus::Succeeded, $run2a->status);
        $this->assertSame(0, FetchTaskRecord::query()->where('ingestion_run_id', $run2a->id)->count());
        $this->assertSame(4, ListingSnapshot::query()->count());

        // Run 2b (past recheck_after_days=3 with identical fixtures): re-fetches all 4 details, zero new snapshots.
        $this->clock->travelTo('2026-12-14 11:00:00');
        $run2b = $this->pollAndDrain('slot-run-002b');
        $this->assertSame(IngestionRunStatus::Succeeded, $run2b->status);
        $this->assertSame(4, FetchTaskRecord::query()->where('ingestion_run_id', $run2b->id)->count());
        $this->assertSame(4, ListingSnapshot::query()->count());
        $this->assertSame(0, ListingChangeEvent::query()->where('materiality', ChangeMateriality::Material->value)->count());

        // Run 3 (+4 days past recheck_after_days=3, with changed salary fixture for slugSalary): creates 1 new snapshot & material change event.
        $this->clock->travelTo('2026-12-18 10:00:00');
        $responses["https://justjoin.it/job-offer/{$slugSalary}"] = [200, $this->fixture('offer-with-salary-changed.html'), ['Content-Type' => 'text/html']];

        $run3 = $this->pollAndDrain('slot-run-0003');
        $this->assertSame(IngestionRunStatus::Succeeded, $run3->status);
        $this->assertSame(5, ListingSnapshot::query()->count());
        $this->assertSame(2, $salaryListing->snapshots()->count());
        $this->assertSame(1, ListingChangeEvent::query()->where('source_listing_id', $salaryListing->id)->where('materiality', ChangeMateriality::Material->value)->count());

        // Run 4: failed detail fetch (HTTP 500) does NOT increment missing runs or remove anything.
        $this->clock->travelTo('2026-12-16 11:00:00');
        $partMissingSalary = str_replace(
            "<url>\n    <loc>https://justjoin.it/job-offer/{$slugSalary}</loc>\n    <lastmod>2026-12-10T10:05:02+00:00</lastmod>\n    <changefreq>daily</changefreq>\n    <priority>0.6</priority>\n  </url>",
            '',
            $this->fixture('sitemap-part0.xml'),
        );
        // Simulate missing offer AND transient 500 on one active offer -> run fails/partial and does not apply lifecycle.
        $this->clock->travelTo('2026-12-21 12:00:00');
        $responses['https://public.justjoin.com/justjoinit/sitemaps/active-jobs/part0.xml'] = [200, $partMissingSalary, ['Content-Type' => 'application/xml']];
        $responses["https://justjoin.it/job-offer/{$slugBad}"] = [500, 'oops', ['Content-Type' => 'text/html']];

        $run4 = $this->pollAndDrain('slot-run-0004');
        $this->assertNotSame(IngestionRunStatus::Succeeded, $run4->status);
        $salaryListing->refresh();
        $this->assertSame(LifecycleStatus::Active, $salaryListing->lifecycle_status);
        $this->assertSame(0, $salaryListing->missing_run_count);

        // Recover HTTP 500 on slugBad; now run 2 complete successful runs missing slugSalary -> stale, then 2 more -> removed.
        $responses["https://justjoin.it/job-offer/{$slugBad}"] = [200, $this->fixture('offer-with-salary.html'), ['Content-Type' => 'text/html']];

        $this->clock->travelTo('2026-12-22 10:00:00');
        $this->pollAndDrain('slot-run-0005');
        $this->clock->travelTo('2026-12-23 10:00:00');
        $this->pollAndDrain('slot-run-0006');
        $salaryListing->refresh();
        $this->assertSame(LifecycleStatus::Stale, $salaryListing->lifecycle_status);

        $this->clock->travelTo('2026-12-24 10:00:00');
        $this->pollAndDrain('slot-run-0007');
        $this->clock->travelTo('2026-12-25 10:00:00');
        $this->pollAndDrain('slot-run-0008');
        $salaryListing->refresh();
        $this->assertSame(LifecycleStatus::Removed, $salaryListing->lifecycle_status);
    }

    public function test_scope_change_records_discovery_sightings_for_tracked_listings_without_creating_new_excluded_listings(): void
    {
        $this->allowHighRateForMultiRunTest(60);

        $slugSalary = 'northwind-software-drupal-php-engineer-warszawa-php';
        $slugNoSalary = 'example-corp-react-developer-k-m--warszawa-javascript';
        $slugMulti = 'example-qa-senior-playwright-engineer-k-m--krakow-testing-38beb5a5';
        $slugBad = 'codex-labs-backend-php-developer-gdansk-php-caf9881e';

        $responses = [
            'https://justjoin.it/sitemaps/active-jobs.xml' => [200, $this->fixture('sitemap-index.xml'), ['Content-Type' => 'application/xml']],
            'https://justjoin.it/sitemaps/active-jobs/part0.xml' => [200, $this->fixture('sitemap-part0.xml'), ['Content-Type' => 'application/xml']],
            "https://justjoin.it/job-offer/{$slugSalary}" => [200, $this->fixture('offer-with-salary.html'), ['Content-Type' => 'text/html']],
            "https://justjoin.it/job-offer/{$slugNoSalary}" => [200, $this->fixture('offer-without-salary.html'), ['Content-Type' => 'text/html']],
            "https://justjoin.it/job-offer/{$slugMulti}" => [200, $this->fixture('offer-multi-contract.html'), ['Content-Type' => 'text/html']],
            "https://justjoin.it/job-offer/{$slugBad}" => [200, $this->fixture('offer-with-salary.html'), ['Content-Type' => 'text/html']],
        ];
        Http::fake(function (Request $req) use (&$responses) {
            [$status, $body, $headers] = $responses[$req->url()] ?? [404, '', []];

            return Http::response($body, $status, $headers);
        });

        // Initial run with php,javascript,testing creates 4 listings.
        $this->pollAndDrain('slot-scope-01');
        $this->assertSame(4, SourceListing::query()->count());

        // Narrow admin scope to `php` only: previously tracked JS listing receives a discovery sighting; a brand-new JS listing is NOT created.
        config(['sift.sources.just_join_it.categories' => ['php']]);
        $extraJsXml = str_replace(
            '</urlset>',
            '<url><loc>https://justjoin.it/job-offer/new-excluded-vue-offer-warszawa-javascript</loc></url></urlset>',
            $this->fixture('sitemap-part0.xml'),
        );
        $responses['https://justjoin.it/sitemaps/active-jobs/part0.xml'] = [200, $extraJsXml, ['Content-Type' => 'application/xml']];

        $this->clock->travelTo('2026-12-14 12:00:00');
        $this->pollAndDrain('slot-scope-02');

        $this->assertSame(4, SourceListing::query()->count());
        $this->assertFalse(SourceListing::query()->where('external_id', 'new-excluded-vue-offer-warszawa-javascript')->exists());
        $jsListing = SourceListing::query()->where('external_id', $slugNoSalary)->firstOrFail();
        $this->assertSame('2026-12-14 12:00:00', $jsListing->last_seen_at->setTimezone('UTC')->format('Y-m-d H:i:s'));
        $this->assertSame(2, ListingObservation::query()->where('source_listing_id', $jsListing->id)->count());
    }

    public function test_a_tracked_city_copy_of_a_multi_city_offer_is_never_fetched_or_removed_while_its_representative_is_listed(): void
    {
        $this->allowHighRateForMultiRunTest(60);

        $warszawa = 'northwind-software-drupal-php-engineer-warszawa-php';
        $krakow = 'northwind-software-drupal-php-engineer-krakow-php';

        $responses = [
            'https://justjoin.it/sitemaps/active-jobs.xml' => [200, $this->fixture('sitemap-index.xml'), ['Content-Type' => 'application/xml']],
            'https://justjoin.it/sitemaps/active-jobs/part0.xml' => [200, $this->fixture('sitemap-part0.xml'), ['Content-Type' => 'application/xml']],
            "https://justjoin.it/job-offer/{$warszawa}" => [200, $this->fixture('offer-with-salary.html'), ['Content-Type' => 'text/html']],
            "https://justjoin.it/job-offer/{$krakow}" => [200, $this->fixture('offer-with-salary.html'), ['Content-Type' => 'text/html']],
        ];
        Http::fake(function (Request $req) use (&$responses) {
            [$status, $body, $headers] = $responses[$req->url()] ?? [404, '', []];

            return Http::response($body, $status, $headers);
        });

        $this->pollAndDrain('slot-variant-01');
        $tracked = SourceListing::query()->where('external_id', $warszawa)->firstOrFail();

        // The board now lists a Kraków copy of the same offer, written a second
        // earlier and placed first: Kraków represents the offer from now on.
        $withCopy = str_replace(
            "<url>\n    <loc>https://justjoin.it/job-offer/{$warszawa}</loc>",
            "<url><loc>https://justjoin.it/job-offer/{$krakow}</loc><lastmod>2026-12-10T10:05:01+00:00</lastmod></url>\n  <url>\n    <loc>https://justjoin.it/job-offer/{$warszawa}</loc>",
            $this->fixture('sitemap-part0.xml'),
        );
        $this->assertNotSame($this->fixture('sitemap-part0.xml'), $withCopy);
        $responses['https://justjoin.it/sitemaps/active-jobs/part0.xml'] = [200, $withCopy, ['Content-Type' => 'application/xml']];

        foreach (['2026-12-15', '2026-12-18', '2026-12-22', '2026-12-24', '2026-12-29'] as $index => $day) {
            $this->clock->travelTo($day.' 10:00:00');
            $run = $this->pollAndDrain('slot-variant-1'.$index);
            $this->assertSame(IngestionRunStatus::Succeeded, $run->status);
            $this->assertFalse(FetchTaskRecord::query()->where('ingestion_run_id', $run->id)->where('external_id', $warszawa)->exists(), 'The copy is never fetched.');
        }

        $tracked->refresh();
        $this->assertSame(LifecycleStatus::Active, $tracked->lifecycle_status);
        $this->assertSame(0, $tracked->missing_run_count);
        $this->assertSame('2026-12-29 10:00:00', $tracked->last_seen_at->setTimezone('UTC')->format('Y-m-d H:i:s'));
        $this->assertTrue(SourceListing::query()->where('external_id', $krakow)->exists(), 'The representative is fetched and tracked.');
    }

    public function test_challenge_page_stops_source_opens_breaker_and_malformed_offer_is_quarantined(): void
    {
        $this->allowHighRateForMultiRunTest(60);

        $slugSalary = 'northwind-software-drupal-php-engineer-warszawa-php';
        $slugNoSalary = 'example-corp-react-developer-k-m--warszawa-javascript';
        $slugMulti = 'example-qa-senior-playwright-engineer-k-m--krakow-testing-38beb5a5';
        $slugBad = 'codex-labs-backend-php-developer-gdansk-php-caf9881e';

        Http::fake([
            'https://justjoin.it/sitemaps/active-jobs.xml' => Http::response($this->fixture('sitemap-index.xml'), 200, ['Content-Type' => 'application/xml']),
            'https://justjoin.it/sitemaps/active-jobs/part0.xml' => Http::response($this->fixture('sitemap-part0.xml'), 200, ['Content-Type' => 'application/xml']),
            "https://justjoin.it/job-offer/{$slugSalary}" => Http::response($this->fixture('offer-missing-jsonld.html'), 200, ['Content-Type' => 'text/html']),
            "https://justjoin.it/job-offer/{$slugNoSalary}" => Http::response($this->fixture('challenge.html'), 200, ['Content-Type' => 'text/html']),
            "https://justjoin.it/job-offer/{$slugMulti}" => Http::response($this->fixture('offer-multi-contract.html'), 200, ['Content-Type' => 'text/html']),
            "https://justjoin.it/job-offer/{$slugBad}" => Http::response($this->fixture('offer-with-salary.html'), 200, ['Content-Type' => 'text/html']),
        ]);

        // The malformed offer is read before the challenge, which stops the run.
        $run = $this->pollAndDrain('slot-chal-01', [$slugSalary]);

        $this->assertSame(IngestionRunStatus::Blocked, $run->status);
        $this->assertGreaterThanOrEqual(1, QuarantinedRecord::query()->count());
        $source = $this->source('just_join_it');
        $this->assertSame(CircuitState::Open, $source->circuit_state);

        // Next poll after circuit opened makes zero HTTP requests.
        Http::fake();
        $runPoll = $this->app->make(RunSourcePoll::class);
        $blocked = $runPoll(new PollRequest('just_join_it', RunSlot::manual('after-breaker'), CorrelationId::fromString(self::CORRELATION)), 1, 3);
        $this->assertSame(IngestionRunStatus::Blocked, $blocked->status);
        Http::assertNothingSent();
    }

    public function test_an_offer_that_expired_before_its_fetch_is_unavailable_and_closes_its_quarantine_record(): void
    {
        $this->allowHighRateForMultiRunTest(60);

        $slugSalary = 'northwind-software-drupal-php-engineer-warszawa-php';
        $slugNoSalary = 'example-corp-react-developer-k-m--warszawa-javascript';
        $slugMulti = 'example-qa-senior-playwright-engineer-k-m--krakow-testing-38beb5a5';
        $slugBad = 'codex-labs-backend-php-developer-gdansk-php-caf9881e';

        $responses = [
            'https://justjoin.it/sitemaps/active-jobs.xml' => [200, $this->fixture('sitemap-index.xml'), ['Content-Type' => 'application/xml']],
            'https://justjoin.it/sitemaps/active-jobs/part0.xml' => [200, $this->fixture('sitemap-part0.xml'), ['Content-Type' => 'application/xml']],
            "https://justjoin.it/job-offer/{$slugSalary}" => [200, $this->fixture('offer-missing-jsonld.html'), ['Content-Type' => 'text/html']],
            "https://justjoin.it/job-offer/{$slugNoSalary}" => [200, $this->fixture('offer-without-salary.html'), ['Content-Type' => 'text/html']],
            "https://justjoin.it/job-offer/{$slugMulti}" => [200, $this->fixture('offer-multi-contract.html'), ['Content-Type' => 'text/html']],
            "https://justjoin.it/job-offer/{$slugBad}" => [200, $this->fixture('offer-with-salary.html'), ['Content-Type' => 'text/html']],
        ];

        Http::fake(function (Request $req) use (&$responses) {
            [$status, $body, $headers] = $responses[$req->url()] ?? [404, '', []];

            return Http::response($body, $status, $headers);
        });

        // Run 1: a page that is broken for another reason is quarantined.
        $this->pollAndDrain('slot-exp-0001');
        $quarantined = QuarantinedRecord::query()->where('external_id', $slugSalary)->sole();
        $this->assertSame(QuarantineStatus::Open, $quarantined->status);

        // Run 2: the offer is now served as expired, with no JSON-LD.
        $this->clock->travelTo('2026-12-15 10:00:00');
        $responses["https://justjoin.it/job-offer/{$slugSalary}"] = [200, $this->fixture('offer-expired.html'), ['Content-Type' => 'text/html']];

        $run2 = $this->pollAndDrain('slot-exp-0002');

        $task = FetchTaskRecord::query()->where('ingestion_run_id', $run2->id)->where('external_id', $slugSalary)->sole();
        $this->assertSame(FetchTaskState::Done, $task->state);
        $this->assertSame(FetchTaskOutcome::Unavailable, $task->outcome);
        $this->assertSame(1, QuarantinedRecord::query()->count());
        $quarantined->refresh();
        $this->assertSame(QuarantineStatus::Resolved, $quarantined->status);
        $this->assertSame($run2->id, $quarantined->resolved_by_run_id);
    }
}

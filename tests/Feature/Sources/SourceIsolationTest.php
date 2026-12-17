<?php

namespace Tests\Feature\Sources;

use App\Modules\Ingestion\Application\Data\FetchRequest;
use App\Modules\Ingestion\Application\Data\PollRequest;
use App\Modules\Ingestion\Application\FetchListingDetail;
use App\Modules\Ingestion\Application\RunSourcePoll;
use App\Modules\Ingestion\Domain\FetchTaskState;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\RunSlot;
use App\Modules\Ingestion\Infrastructure\Models\FetchTaskRecord;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use App\Modules\Sources\Infrastructure\Adapters\TheProtocol\TheProtocolAdapter;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Shared\Http\HostResolver;
use App\Shared\Observability\CorrelationId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeHostResolver;
use Tests\Support\FrozenClock;
use Tests\Support\OperatesSources;
use Tests\Support\RunsArtisanCommands;
use Tests\Support\SourceDetailPages;
use Tests\TestCase;

/**
 * Verifies source failure isolation across all five real adapters: one failing
 * source does not prevent the other four from completing cleanly.
 */
final class SourceIsolationTest extends TestCase
{
    use OperatesSources, RefreshDatabase, RunsArtisanCommands;

    private const CORRELATION = '5f2504e0-4f89-41d3-9a0c-0305e82c3310';

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = $this->freezeClockAt('2026-12-11 10:00:00');
        $this->app->instance(HostResolver::class, new FakeHostResolver);
        $this->seedSources();
        $this->command('taxonomy:sync')->assertSuccessful();
    }

    public function test_one_source_failing_leaves_the_other_four_completing(): void
    {
        Queue::fake();

        config([
            'sift.sources.just_join_it.categories' => ['php'],
            'sift.sources.no_fluff_jobs.lists' => ['php'],
            'sift.sources.no_fluff_jobs.pages_per_list' => 1,
            'sift.sources.bulldogjob.lists' => ['PHP'],
            'sift.sources.the_protocol.slug_keywords' => ['php'],
            'sift.sources.pracuj_pl.keywords' => ['php'],
            'sift.sources.pracuj_pl.pages_per_keyword' => 1,
        ]);

        foreach (['just_join_it', 'no_fluff_jobs', 'bulldogjob', 'the_protocol', 'pracuj_pl'] as $code) {
            $this->enableWithHighRate($code, 60);
        }

        $routes = [
            // just_join_it fails at discovery with HTTP 500.
            'https://justjoin.it/sitemaps/active-jobs.xml' => [500, 'Upstream failure', ['Content-Type' => 'text/plain']],
            // Other three return valid fixtures.
            'https://nofluffjobs.com/pl/php' => [200, $this->fixture('no_fluff_jobs', 'list-page-1.html'), ['Content-Type' => 'text/html']],
            'https://bulldogjob.pl/companies/jobs/s/skills,PHP' => [200, $this->fixture('bulldogjob', 'list-php.html'), ['Content-Type' => 'text/html']],
            TheProtocolAdapter::SITEMAP_INDEX_URL => [200, $this->fixture('the_protocol', 'sitemap-index.xml'), ['Content-Type' => 'application/xml']],
            'https://static.theprotocol.it/sitemaps/CurrentOffers/sitemap1.xml' => [200, $this->fixture('the_protocol', 'sitemap-part1.xml'), ['Content-Type' => 'application/xml']],
            'https://theprotocol.it/szczegoly/praca/senior-php-laravel-developer-warszawa,oferta,11111111-1111-1111-1111-111111111111' => [200, $this->fixture('the_protocol', 'offer-php-full.html'), ['Content-Type' => 'text/html']],
            'https://www.pracuj.pl/praca/php;kw' => [200, $this->fixture('pracuj_pl', 'list-php-page-1.html'), ['Content-Type' => 'text/html']],
        ];

        Http::fake(static function (Request $request) use ($routes) {
            if (($offer = SourceDetailPages::response($request->url())) !== null) {
                return $offer;
            }

            [$status, $body, $headers] = $routes[$request->url()] ?? [404, 'Not found', ['Content-Type' => 'text/plain']];

            return Http::response($body, $status, $headers);
        });

        $jjiRun = $this->pollAndDrain('just_join_it', 'iso-just-join-it', 1, 1);
        $nfjRun = $this->pollAndDrain('no_fluff_jobs', 'iso-no-fluff-jobs');
        $bdjRun = $this->pollAndDrain('bulldogjob', 'iso-bulldogjob');
        $tpRun = $this->pollAndDrain('the_protocol', 'iso-the-protocol');
        $ppRun = $this->pollAndDrain('pracuj_pl', 'iso-pracuj-pl');

        $this->assertSame(IngestionRunStatus::Failed, $jjiRun->status);
        $this->assertSame(IngestionRunStatus::Partial, $nfjRun->status);
        $this->assertSame(IngestionRunStatus::Partial, $bdjRun->status);
        $this->assertSame(IngestionRunStatus::Succeeded, $tpRun->status);
        $this->assertSame(IngestionRunStatus::Partial, $ppRun->status);

        $jjiSource = Source::query()->where('code', 'just_join_it')->sole();
        $nfjSource = Source::query()->where('code', 'no_fluff_jobs')->sole();
        $bdjSource = Source::query()->where('code', 'bulldogjob')->sole();
        $tpSource = Source::query()->where('code', 'the_protocol')->sole();
        $ppSource = Source::query()->where('code', 'pracuj_pl')->sole();

        $this->assertSame(0, SourceListing::query()->where('source_id', $jjiSource->id)->count());
        $this->assertGreaterThan(0, SourceListing::query()->where('source_id', $nfjSource->id)->count());
        $this->assertGreaterThan(0, SourceListing::query()->where('source_id', $bdjSource->id)->count());
        $this->assertGreaterThan(0, SourceListing::query()->where('source_id', $tpSource->id)->count());
        $this->assertGreaterThan(0, SourceListing::query()->where('source_id', $ppSource->id)->count());
    }

    private function enableWithHighRate(string $code, int $rpm): void
    {
        $this->app->make(SetSourceEnabled::class)($code, true);
        $base = $this->app->make(GetEffectivePolicy::class)($code)?->terms;
        $this->assertNotNull($base);

        $this->app->make(PublishSourcePolicyVersion::class)($code, new SourcePolicyTerms(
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

    private function pollAndDrain(string $code, string $slot, int $attempt = 1, int $maxAttempts = 3): IngestionRunRecord
    {
        $outcome = $this->app->make(RunSourcePoll::class)(
            new PollRequest($code, RunSlot::manual($slot), CorrelationId::fromString(self::CORRELATION)),
            $attempt,
            $maxAttempts,
        );

        $fetchHandler = $this->app->make(FetchListingDetail::class);

        while (true) {
            $openTasks = FetchTaskRecord::query()
                ->where('ingestion_run_id', $outcome->runId)
                ->where('state', FetchTaskState::Pending)
                ->whereNotNull('activated_at')
                ->orderBy('created_at')
                ->get();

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

    private function fixture(string $board, string $name): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/Sources/'.$board.'/'.$name));
    }
}

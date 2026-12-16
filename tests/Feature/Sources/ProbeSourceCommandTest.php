<?php

namespace Tests\Feature\Sources;

use App\Modules\Ingestion\Infrastructure\Models\FetchTaskRecord;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Listings\Infrastructure\Models\ListingObservation;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Domain\CircuitState;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Shared\Http\HostResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeHostResolver;
use Tests\Support\FrozenClock;
use Tests\Support\OperatesSources;
use Tests\Support\PolicyFixtures;
use Tests\Support\RunsArtisanCommands;
use Tests\TestCase;

class ProbeSourceCommandTest extends TestCase
{
    use OperatesSources, RefreshDatabase, RunsArtisanCommands;

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = $this->freezeClockAt('2026-12-11 12:00:00');
        $this->app->instance(HostResolver::class, new FakeHostResolver);
        $this->seedSources();
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/Sources/just_join_it/'.$name));
    }

    private function allowHighRate(): void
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
            requestsPerMinute: 60,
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

    public function test_probe_refuses_disabled_reviewing_closed_window_and_open_circuit_with_zero_requests(): void
    {
        Http::fake();

        $this->command('sources:probe', ['source' => 'just_join_it'])
            ->expectsOutputToContain('source_disabled')
            ->assertFailed();

        $this->app->make(PublishSourcePolicyVersion::class)(
            'pracuj_pl',
            PolicyFixtures::terms(status: SourcePolicyStatus::Reviewing, automatedAccess: false, allowedHosts: ['www.pracuj.pl']),
        );

        $this->command('sources:probe', ['source' => 'pracuj_pl'])
            ->expectsOutputToContain('status_not_approved')
            ->assertFailed();

        $this->app->make(SetSourceEnabled::class)('just_join_it', true);
        $this->clock->travelTo('2026-12-12 12:00:00');

        $this->command('sources:probe', ['source' => 'just_join_it'])
            ->expectsOutputToContain('outside_polling_window')
            ->assertFailed();

        Source::query()->where('code', 'fake_source')->update([
            'circuit_state' => CircuitState::Open->value,
            'circuit_reason' => 'access_blocked',
            'circuit_opened_at' => '2026-12-12 11:00:00+00',
            'circuit_cooldown_seconds' => 86400,
        ]);

        $this->command('sources:probe', ['source' => 'fake_source'])
            ->expectsOutputToContain('circuit_open')
            ->assertFailed();

        Http::assertNothingSent();
    }

    public function test_probe_succeeds_for_fake_source_without_writing_any_listing_or_run(): void
    {
        $this->command('sources:probe', ['source' => 'fake_source', '--limit' => 2])
            ->expectsOutputToContain('Probe finished without writing to listing tables.')
            ->assertSuccessful();

        $this->assertSame(0, SourceListing::query()->count());
        $this->assertSame(0, ListingSnapshot::query()->count());
        $this->assertSame(0, ListingObservation::query()->count());
        $this->assertSame(0, IngestionRunRecord::query()->count());
        $this->assertSame(0, FetchTaskRecord::query()->count());
    }

    public function test_probe_runs_just_join_it_discovery_and_normalization_and_only_dumps_when_requested(): void
    {
        $this->app->make(SetSourceEnabled::class)('just_join_it', true);
        $this->allowHighRate();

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
            'https://justjoin.it/job-offer/northwind-software-drupal-php-engineer-warszawa-php' => Http::response(
                $this->fixture('offer-with-salary.html'),
                200,
                ['Content-Type' => 'text/html'],
            ),
        ]);

        $dumpDir = storage_path('framework/testing/probe-dumps-'.uniqid('', true));

        try {
            $this->command('sources:probe', [
                'source' => 'just_join_it',
                '--limit' => 1,
                '--dump-dir' => $dumpDir,
            ])
                ->expectsOutputToContain('Drupal PHP Engineer')
                ->expectsOutputToContain('Northwind Software')
                ->expectsOutputToContain('100-120 PLN/hour net [B2B]')
                ->expectsOutputToContain('Probe finished without writing to listing tables.')
                ->assertSuccessful();

            $dumpedFile = $dumpDir.'/just_join_it-northwind-software-drupal-php-engineer-warszawa-php.html';
            $this->assertFileExists($dumpedFile);
            $this->assertStringContainsString('Drupal PHP Engineer', (string) file_get_contents($dumpedFile));
        } finally {
            if (is_dir($dumpDir)) {
                array_map('unlink', glob($dumpDir.'/*') ?: []);
                @rmdir($dumpDir);
            }
        }

        $this->assertSame(0, SourceListing::query()->count());
        $this->assertSame(0, IngestionRunRecord::query()->count());
    }
}

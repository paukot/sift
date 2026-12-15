<?php

namespace Tests\Feature\Ingestion;

use App\Modules\Ingestion\Application\Contracts\RawArtifactStore;
use App\Modules\Ingestion\Application\Data\PollRequest;
use App\Modules\Ingestion\Application\Data\RawArtifactInput;
use App\Modules\Ingestion\Application\PurgeRawArtifactsForSource;
use App\Modules\Ingestion\Application\RunSourcePoll;
use App\Modules\Ingestion\Application\StoreRawArtifact;
use App\Modules\Ingestion\Domain\RunSlot;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Ingestion\Infrastructure\Models\RawSourceRecord;
use App\Modules\Listings\Application\PurgeListingText;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Sources\Application\Contracts\SourceAdapter;
use App\Modules\Sources\Application\Contracts\SourceHttpClientFactory;
use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\AcquisitionProvenance;
use App\Modules\Sources\Application\Data\DiscoveryCursor;
use App\Modules\Sources\Application\Data\DiscoveryPage;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\NormalizationContext;
use App\Modules\Sources\Application\Data\SourceCapabilities;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SourceAdapterRegistry;
use App\Modules\Sources\Domain\AllowedPath;
use App\Modules\Sources\Domain\MetadataPermission;
use App\Modules\Sources\Domain\SourcePermissions;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use App\Modules\Sources\Infrastructure\Adapters\Fake\FakeSourceAdapter;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Shared\Clock\Clock;
use App\Shared\Observability\CorrelationId;
use Database\Seeders\SourceSeeder;
use Database\Seeders\TaxonomySeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FrozenClock;
use Tests\Support\ScriptedSourceAdapterFactory;
use Tests\TestCase;

class RawArtifactStoreTest extends TestCase
{
    use RefreshDatabase;

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('raw');
        $this->clock = new FrozenClock('2026-12-11 12:00:00');
        $this->app->instance(Clock::class, $this->clock);
        $this->app->make(SourceSeeder::class)->setContainer($this->app)();
        $this->app->make(TaxonomySeeder::class)->setContainer($this->app)();
    }

    public function test_raw_body_is_not_stored_when_policy_forbids_or_retention_is_zero(): void
    {
        $source = Source::query()->where('code', 'fake_source')->sole();
        $policy = $this->app->make(GetEffectivePolicy::class)('fake_source');
        $this->assertNotNull($policy);

        $input = new RawArtifactInput(
            sourceId: $source->id,
            sourceCode: 'fake_source',
            runId: '00000000-0000-7000-8000-000000000001',
            externalId: 'ext-1',
            url: 'https://example.test/jobs/1?secret=abc',
            rawBody: '<html>raw</html>',
            httpStatus: 200,
            contentType: 'text/html',
            retrievedAt: $this->clock->now()->toDateTimeImmutable(),
        );

        $store = $this->app->make(StoreRawArtifact::class);
        $this->assertNull($store($input, $policy), 'Default policy forbids raw body.');

        $allowedZeroDays = $this->app->make(PublishSourcePolicyVersion::class)(
            'fake_source',
            $this->termsWithRaw(storeRaw: true, retentionDays: 0, storeDescription: false),
        );
        $this->assertNull($store($input, $allowedZeroDays), 'Retention days 0 must not store raw body.');
        $this->assertSame(0, RawSourceRecord::query()->count());
        $this->assertSame([], Storage::disk('raw')->allFiles());
    }

    public function test_raw_body_is_stored_gzipped_with_sanitized_metadata_linked_to_snapshot_and_pruned_on_expiry(): void
    {
        $this->app->make(PublishSourcePolicyVersion::class)(
            'fake_source',
            $this->termsWithRaw(storeRaw: true, retentionDays: 7, storeDescription: true),
        );

        $inner = new FakeSourceAdapter($this->clock);
        $withRawAdapter = new class($inner) implements SourceAdapter
        {
            public function __construct(private readonly FakeSourceAdapter $real) {}

            public function capabilities(): SourceCapabilities
            {
                return $this->real->capabilities();
            }

            public function discover(DiscoveryCursor $cursor, SourcePolicy $policy): DiscoveryPage
            {
                return $this->real->discover($cursor, $policy);
            }

            public function fetch(ListingReference $reference, SourcePolicy $policy): AcquiredListing
            {
                $acq = $this->real->fetch($reference, $policy);

                return new AcquiredListing(
                    reference: $acq->reference,
                    provenance: new AcquisitionProvenance(
                        sourceCode: $acq->provenance->sourceCode,
                        canonicalUrl: $acq->provenance->canonicalUrl.'?cookie=bad',
                        acquiredAt: $acq->provenance->acquiredAt,
                        policyVersion: $acq->provenance->policyVersion,
                        adapterVersion: $acq->provenance->adapterVersion,
                        contentHash: $acq->provenance->contentHash,
                    ),
                    data: $acq->data,
                    rawBody: '<html><body>Offer '.$reference->externalId.'</body></html>',
                    httpStatus: 200,
                    contentType: 'text/html; charset=utf-8',
                );
            }

            public function normalize(AcquiredListing $listing, NormalizationContext $context): ListingCandidate
            {
                $candidate = $this->real->normalize($listing, $context);

                return new ListingCandidate(...array_replace(get_object_vars($candidate), [
                    'description' => 'Full offer description text.',
                ]));
            }
        };

        $this->app->singleton(SourceAdapterRegistry::class, fn ($app): SourceAdapterRegistry => new SourceAdapterRegistry(
            ['fake_source' => new ScriptedSourceAdapterFactory($withRawAdapter)],
            $app->make(SourceHttpClientFactory::class),
        ));

        ($this->app->make(RunSourcePoll::class))(
            new PollRequest('fake_source', RunSlot::manual('slot-raw-0001'), CorrelationId::generate()),
            1,
            3,
        );

        $rawRecords = RawSourceRecord::query()->get();
        $this->assertCount(3, $rawRecords);

        $first = $rawRecords->first();
        $this->assertNotNull($first);
        $this->assertStringStartsWith('fake_source/2026/12/', $first->storage_key);
        $this->assertStringEndsWith('.gz', $first->storage_key);
        $this->assertTrue(Storage::disk('raw')->exists($first->storage_key));
        $this->assertSame('https://fake-source.test/jobs/'.$first->external_id, $first->canonical_url);
        $this->assertEquals([
            'status' => 200,
            'content_type' => 'text/html; charset=utf-8',
            'final_url' => 'https://fake-source.test/jobs/'.$first->external_id,
            'retrieved_at' => '2026-12-11T12:00:00Z',
        ], $first->http_meta);
        $this->assertEquals(new DateTimeImmutable('2026-12-18 12:00:00+00'), $first->expires_at->toDateTimeImmutable());

        $compressed = Storage::disk('raw')->get($first->storage_key);
        $this->assertIsString($compressed);
        $this->assertSame('<html><body>Offer '.$first->external_id.'</body></html>', gzdecode($compressed));

        $this->assertSame(3, ListingSnapshot::query()->whereNotNull('raw_record_id')->count());
        $this->assertSame(3, ListingSnapshot::query()->whereNotNull('description')->count());

        // PurgeListingText clears descriptions while keeping description_hash intact.
        $sourceId = Source::query()->where('code', 'fake_source')->sole()->id;
        $cleared = $this->app->make(PurgeListingText::class)($sourceId);
        $this->assertSame(3, $cleared);
        $this->assertSame(0, ListingSnapshot::query()->whereNotNull('description')->count());
        $this->assertSame(3, ListingSnapshot::query()->whereNotNull('description_hash')->count());

        // Not expired yet at +6 days.
        $this->clock->travelTo('2026-12-17 12:00:00');
        Artisan::call('ingestion:prune-raw');
        $this->assertSame(3, RawSourceRecord::query()->whereNull('deleted_at')->count());

        // Expired at +7 days: command deletes files and sets deleted_at.
        $this->clock->travelTo('2026-12-18 12:00:01');
        Artisan::call('ingestion:prune-raw');
        $this->assertSame(0, RawSourceRecord::query()->whereNull('deleted_at')->count());
        $this->assertSame([], Storage::disk('raw')->allFiles());
    }

    public function test_purge_raw_artifacts_for_source_deletes_only_that_sources_files(): void
    {
        $fake = Source::query()->where('code', 'fake_source')->sole();
        $other = Source::factory()->create(['code' => 'other_board']);

        $store = $this->app->make(RawArtifactStore::class);
        $runA = IngestionRunRecord::factory()->create([
            'source_id' => $fake->id,
            'source_policy_id' => $fake->openPolicy()->firstOrFail()->id,
        ]);
        $runB = IngestionRunRecord::factory()->create(['source_id' => $other->id]);

        $idA = $store->store(new RawArtifactInput($fake->id, 'fake_source', $runA->id, 'a1', 'https://a.test/1', 'body-a', 200, 'text/html', $this->clock->now()->toDateTimeImmutable()), 10);
        $idB = $store->store(new RawArtifactInput($other->id, 'other_board', $runB->id, 'b1', 'https://b.test/1', 'body-b', 200, 'text/html', $this->clock->now()->toDateTimeImmutable()), 10);

        $this->assertSame(1, $this->app->make(PurgeRawArtifactsForSource::class)($fake->id));

        $this->assertNotNull(RawSourceRecord::query()->findOrFail($idA)->deleted_at);
        $this->assertNull(RawSourceRecord::query()->findOrFail($idB)->deleted_at);
        $this->assertFalse(Storage::disk('raw')->exists(RawSourceRecord::query()->findOrFail($idA)->storage_key));
        $this->assertTrue(Storage::disk('raw')->exists(RawSourceRecord::query()->findOrFail($idB)->storage_key));
    }

    private function termsWithRaw(bool $storeRaw, int $retentionDays, bool $storeDescription): SourcePolicyTerms
    {
        return new SourcePolicyTerms(
            status: SourcePolicyStatus::Approved,
            acquisitionMethod: 'manual_fixture',
            permissions: new SourcePermissions(
                automatedAccess: true,
                storeRawBody: $storeRaw,
                storeDescription: $storeDescription,
                metadata: ['title' => MetadataPermission::Allowed],
            ),
            allowedHosts: ['fake-source.test'],
            allowedPaths: [new AllowedPath('fake-source.test', '/jobs/*')],
            forbiddenPaths: ['/api/'],
            robotsSignals: [],
            requestsPerMinute: 60,
            maxConcurrency: 1,
            rawBodyRetentionDays: $retentionDays,
            normalizedHistoryRetentionDays: 730,
            linkBackRequired: true,
            showSourceName: true,
            robotsReviewedAt: new DateTimeImmutable('2026-12-11T00:00:00Z'),
            termsReviewedAt: new DateTimeImmutable('2026-12-11T00:00:00Z'),
            nextReviewAt: new DateTimeImmutable('2027-03-11T00:00:00Z'),
        );
    }
}

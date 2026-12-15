<?php

namespace Tests\Feature\Ingestion;

use App\Modules\Ingestion\Application\Contracts\QuarantinedRecordRepository;
use App\Modules\Ingestion\Application\Data\PollRequest;
use App\Modules\Ingestion\Application\DiscardQuarantinedRecord;
use App\Modules\Ingestion\Application\QuarantineRecord;
use App\Modules\Ingestion\Application\RunSourcePoll;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Ingestion\Domain\QuarantineStage;
use App\Modules\Ingestion\Domain\QuarantineStatus;
use App\Modules\Ingestion\Domain\RunSlot;
use App\Modules\Ingestion\Infrastructure\Models\IngestionErrorRecord;
use App\Modules\Ingestion\Infrastructure\Models\IngestionRunRecord;
use App\Modules\Ingestion\Infrastructure\Models\QuarantinedRecord;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Sources\Application\Contracts\SourceHttpClientFactory;
use App\Modules\Sources\Application\Data\AcquiredListing;
use App\Modules\Sources\Application\Data\DiscoveryCursor;
use App\Modules\Sources\Application\Data\DiscoveryPage;
use App\Modules\Sources\Application\Data\ListingCandidate;
use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\SourceAdapterRegistry;
use App\Modules\Sources\Domain\Failure\ParseChanged;
use App\Modules\Sources\Infrastructure\Adapters\Fake\FakeSourceAdapter;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Shared\Clock\Clock;
use App\Shared\Observability\CorrelationId;
use Database\Seeders\SourceSeeder;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CapturesLogs;
use Tests\Support\FrozenClock;
use Tests\Support\ScriptedSourceAdapter;
use Tests\Support\ScriptedSourceAdapterFactory;
use Tests\TestCase;

class QuarantineTest extends TestCase
{
    use CapturesLogs, RefreshDatabase;

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = new FrozenClock('2026-12-11 12:00:00');
        $this->app->instance(Clock::class, $this->clock);
        $this->app->make(SourceSeeder::class)->setContainer($this->app)();
        $this->app->make(TaxonomySeeder::class)->setContainer($this->app)();
    }

    public function test_quarantine_upserts_open_records_strips_sensitive_data_and_auto_resolves_on_success(): void
    {
        $state = new class
        {
            public bool $broken = true;
        };
        $adapter = new ScriptedSourceAdapter(
            new FakeSourceAdapter($this->clock),
            onDiscover: fn (DiscoveryCursor $cursor): DiscoveryPage => new DiscoveryPage([
                new ListingReference('fake_source', 'fake-001', 'https://example.test/jobs/fake-001?token=secret&utm=1'),
                new ListingReference('fake_source', 'fake-002', 'https://example.test/jobs/fake-002'),
            ], null),
            onNormalize: function (ListingCandidate $candidate, AcquiredListing $acquired) use ($state): ListingCandidate {
                if ($state->broken && $candidate->externalId === 'fake-001') {
                    throw new ParseChanged(
                        'Selector missing on https://example.test/jobs/fake-001?token=secret',
                        'fake_source',
                        'missing_salary_block',
                        context: [
                            'selector' => 'div[data-testid="salary"]',
                            'field_name' => 'salary',
                            'description' => 'Third party HTML body must be dropped',
                            'recruiter_email' => 'hr@company.test',
                        ],
                    );
                }

                return $candidate;
            },
        );

        $this->app->singleton(SourceAdapterRegistry::class, fn ($app): SourceAdapterRegistry => new SourceAdapterRegistry(
            ['fake_source' => new ScriptedSourceAdapterFactory($adapter)],
            $app->make(SourceHttpClientFactory::class),
        ));

        $poll = $this->app->make(RunSourcePoll::class);
        $poll(new PollRequest('fake_source', RunSlot::manual('slot-q-0001'), CorrelationId::generate()), 1, 3);
        $poll(new PollRequest('fake_source', RunSlot::manual('slot-q-0002'), CorrelationId::generate()), 1, 3);

        // fake-002 succeeded in both runs; fake-001 is quarantined once with occurrences = 2.
        $this->assertSame(1, SourceListing::query()->where('external_id', 'fake-002')->count());
        $this->assertSame(0, SourceListing::query()->where('external_id', 'fake-001')->count());

        $quarantined = QuarantinedRecord::query()->sole();
        $this->assertSame('fake-001', $quarantined->external_id);
        $this->assertSame('https://example.test/jobs/fake-001', $quarantined->url);
        $this->assertSame(QuarantineStage::Parse, $quarantined->stage);
        $this->assertSame('parse_changed', $quarantined->failure_category);
        $this->assertSame('missing_salary_block', $quarantined->reason_code);
        $this->assertSame(QuarantineStatus::Open, $quarantined->status);
        $this->assertSame(2, $quarantined->occurrences);
        $this->assertSame('div[data-testid="salary"]', $quarantined->context['selector']);
        $this->assertSame('salary', $quarantined->context['field_name']);
        $this->assertArrayNotHasKey('description', $quarantined->context);
        $this->assertArrayNotHasKey('recruiter_email', $quarantined->context);
        $this->assertStringNotContainsString('token=secret', $quarantined->message);

        $secondRun = IngestionRunRecord::query()->orderByDesc('created_at')->firstOrFail();
        $this->assertSame(IngestionRunStatus::Partial, $secondRun->status);
        $this->assertSame(1, $secondRun->metrics['quarantined']);
        $this->assertSame(1, $secondRun->metrics['parse_failures']);

        // When fake-001 parses cleanly on run 3, the open quarantine record auto-resolves.
        $state->broken = false;
        $this->clock->travelTo('2026-12-11 13:00:00');
        $poll(new PollRequest('fake_source', RunSlot::manual('slot-q-0003'), CorrelationId::generate()), 1, 3);

        $quarantined->refresh();
        $thirdRun = IngestionRunRecord::query()->orderByDesc('created_at')->firstOrFail();
        $this->assertSame(IngestionRunStatus::Succeeded, $thirdRun->status);
        $this->assertSame(QuarantineStatus::Resolved, $quarantined->status);
        $this->assertSame($thirdRun->id, $quarantined->resolved_by_run_id);
        $this->assertNotNull($quarantined->resolved_at);
    }

    public function test_page_level_parse_changed_quarantines_without_external_id_and_can_be_discarded(): void
    {
        $this->captureLogs();
        $adapter = new ScriptedSourceAdapter(
            new FakeSourceAdapter($this->clock),
            onDiscover: fn (): DiscoveryPage => throw new ParseChanged('Missing postings wrapper', 'fake_source', 'missing_wrapper'),
        );
        $this->app->singleton(SourceAdapterRegistry::class, fn ($app): SourceAdapterRegistry => new SourceAdapterRegistry(
            ['fake_source' => new ScriptedSourceAdapterFactory($adapter)],
            $app->make(SourceHttpClientFactory::class),
        ));

        $poll = $this->app->make(RunSourcePoll::class);
        $poll(new PollRequest('fake_source', RunSlot::manual('page-fail'), CorrelationId::generate()), 1, 3);

        $run = IngestionRunRecord::query()->sole();
        $this->assertSame(IngestionRunStatus::Failed, $run->status);
        $this->assertSame(1, $run->metrics['quarantined']);
        $this->assertSame(1, $run->metrics['parse_failures']);
        $this->assertSame(1, IngestionErrorRecord::query()->count());

        $record = QuarantinedRecord::query()->sole();
        $this->assertNull($record->external_id);
        $this->assertSame(QuarantineStage::Discover, $record->stage);

        $sourceId = Source::query()->where('code', 'fake_source')->sole()->id;
        $this->assertSame([$sourceId => 1], $this->app->make(QuarantinedRecordRepository::class)->openCountsBySource([$sourceId]));

        $this->assertTrue($this->app->make(DiscardQuarantinedRecord::class)($record->id, 'Verified removed on board.'));
        $record->refresh();
        $this->assertSame(QuarantineStatus::Discarded, $record->status);
        $this->assertSame('Verified removed on board.', $record->resolution_note);
        $this->assertSame([$sourceId => 0], $this->app->make(QuarantinedRecordRepository::class)->openCountsBySource([$sourceId]));
        $this->assertCount(1, $this->capturedRecords('ingestion.quarantine.discarded'));
    }

    public function test_quarantine_service_sanitizes_control_chars_and_long_strings(): void
    {
        $source = Source::query()->where('code', 'fake_source')->sole();
        $run = IngestionRunRecord::factory()->create(['source_id' => $source->id, 'source_policy_id' => $source->openPolicy()->firstOrFail()->id]);

        $id = $this->app->make(QuarantineRecord::class)->fromThrowable(
            sourceId: $source->id,
            runId: $run->id,
            stage: QuarantineStage::Parse,
            error: new ParseChanged("Broken\n\tselector", 'fake_source', 'bad_shape'),
            externalId: 'ext-9',
            url: 'https://user:pass@fake-source.test/jobs/ext-9?api_key=xyz#frag',
            context: ['long' => str_repeat('x', 300), 'body_html' => '<div>secret</div>'],
        );

        $record = QuarantinedRecord::query()->findOrFail($id);
        $this->assertSame('https://fake-source.test/jobs/ext-9', $record->url);
        $this->assertSame('Broken selector', $record->message);
        $this->assertArrayNotHasKey('body_html', $record->context);
        $this->assertLessThanOrEqual(200, mb_strlen((string) $record->context['long']));
    }
}

<?php

namespace Tests\Feature\Matching;

use App\Models\User;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Matching\Application\PresetDocumentRejected;
use App\Modules\Matching\Application\PresetDocuments;
use App\Modules\Matching\Application\PreviewPreset;
use App\Modules\Matching\Infrastructure\Models\MatchEvaluationRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\RecordsListings;
use Tests\TestCase;

class PreviewPresetTest extends TestCase
{
    use RecordsListings, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->setUpListings();
        $this->admin = User::factory()->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function document(array $overrides = []): array
    {
        return array_merge([
            'name' => 'PHP backend',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php'], 'preferred' => ['laravel']],
            'workModes' => ['remote', 'hybrid'],
            'eligibilityThreshold' => 50,
            'notificationThreshold' => 60,
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function listing(string $externalId, array $overrides = []): SourceListing
    {
        $this->record($this->newRun(), ['externalId' => $externalId, 'canonicalUrl' => 'https://jobs.example.test/'.$externalId, ...$overrides]);

        return SourceListing::query()->where('external_id', $externalId)->firstOrFail();
    }

    /**
     * @return array<string, int>
     */
    private function rowCounts(): array
    {
        $counts = [];

        foreach (DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename") as $table) {
            $counts[$table->tablename] = DB::table($table->tablename)->count();
        }

        return $counts;
    }

    public function test_a_preview_counts_what_the_configuration_selects_and_excludes(): void
    {
        $this->listing('remote-1', ['workMode' => ListingWorkMode::Remote]);
        $this->listing('hybrid-1');
        $this->listing('onsite-1', ['workMode' => ListingWorkMode::Onsite]);

        $preview = app(PreviewPreset::class)->forDocument($this->document());

        $this->assertSame(3, $preview->evaluatedCount);
        $this->assertSame(2, $preview->eligibleCount);
        $this->assertSame(1, $preview->excludedCount);
        $this->assertFalse($preview->hasNoMatches());
        $this->assertSame(['WORK_MODE_MISMATCH' => 1], $preview->exclusionsByReason);
        $this->assertCount(2, $preview->includedSamples);
        $this->assertCount(1, $preview->excludedSamples);
        $this->assertSame('Senior PHP Developer', $preview->excludedSamples[0]->title);
        $this->assertFalse($preview->excludedSamples[0]->result->eligible);
        $this->assertTrue($preview->includedSamples[0]->result->eligible);
        $this->assertGreaterThanOrEqual($preview->includedSamples[1]->result->score, $preview->includedSamples[0]->result->score);
    }

    public function test_a_preview_writes_nothing_anywhere(): void
    {
        $this->listing('remote-1', ['workMode' => ListingWorkMode::Remote]);
        $this->listing('onsite-1', ['workMode' => ListingWorkMode::Onsite]);
        Queue::fake();
        $before = $this->rowCounts();

        app(PreviewPreset::class)->forDocument($this->document());
        app(PresetDocuments::class)->preview($this->document(['name' => 'Another draft']));

        $this->assertSame($before, $this->rowCounts());
        $this->assertSame(0, MatchEvaluationRecord::query()->count());
        Queue::assertNothingPushed();
    }

    public function test_previewing_a_stored_version_leaves_the_preset_inactive_and_unevaluated(): void
    {
        $this->listing('remote-1', ['workMode' => ListingWorkMode::Remote]);
        $version = app(CreatePreset::class)($this->admin->tenant_id, $this->admin->id, $this->document());
        $before = $this->rowCounts();

        $preview = app(PreviewPreset::class)->forVersion($version->id);

        $this->assertSame(1, $preview->eligibleCount);
        $this->assertSame($before, $this->rowCounts());
    }

    public function test_a_configuration_that_selects_nothing_has_no_matches(): void
    {
        $this->listing('remote-1', ['workMode' => ListingWorkMode::Remote]);

        $preview = app(PreviewPreset::class)->forDocument($this->document(['skills' => ['requiredAny' => ['python'], 'preferred' => []]]));

        $this->assertTrue($preview->hasNoMatches());
        $this->assertSame(1, $preview->evaluatedCount);
        $this->assertSame(1, $preview->excludedCount);
        $this->assertArrayHasKey('REQUIRED_SKILL_MISSING', $preview->exclusionsByReason);
        $this->assertSame([], $preview->includedSamples);
    }

    public function test_an_empty_stock_is_evaluated_as_zero_listings(): void
    {
        $preview = app(PreviewPreset::class)->forDocument($this->document());

        $this->assertSame(0, $preview->evaluatedCount);
        $this->assertTrue($preview->hasNoMatches());
        $this->assertSame([], $preview->exclusionsByReason);
    }

    public function test_removed_listings_are_not_evaluated(): void
    {
        $this->listing('live-1', ['workMode' => ListingWorkMode::Remote]);
        $removed = $this->listing('gone-1', ['workMode' => ListingWorkMode::Remote]);
        $removed->forceFill(['lifecycle_status' => LifecycleStatus::Removed])->save();

        $this->assertSame(1, app(PreviewPreset::class)->forDocument($this->document())->evaluatedCount);
    }

    public function test_the_alert_estimate_counts_listings_over_the_notification_threshold_and_the_last_week(): void
    {
        $this->listing('fresh-1', ['workMode' => ListingWorkMode::Remote]);
        $old = $this->listing('old-1', ['workMode' => ListingWorkMode::Remote]);
        $old->forceFill(['first_seen_at' => $this->clock->now()->subDays(30)])->save();

        $preview = app(PreviewPreset::class)->forDocument($this->document(['eligibilityThreshold' => 10, 'notificationThreshold' => 10]));
        $demanding = app(PreviewPreset::class)->forDocument($this->document([
            'eligibilityThreshold' => 10,
            'notificationThreshold' => 100,
            'skills' => ['requiredAny' => ['php'], 'preferred' => ['laravel', 'redis', 'postgresql']],
        ]));

        $this->assertSame(2, $preview->alertEligibleCount);
        $this->assertSame(1, $preview->alertsLastSevenDays);
        $this->assertSame(2, $demanding->eligibleCount, 'still selected');
        $this->assertSame(0, $demanding->alertEligibleCount, 'but below the notification threshold');
        $this->assertSame(0, $demanding->alertsLastSevenDays);
    }

    public function test_samples_are_capped_and_ordered_by_score_then_listing_id(): void
    {
        foreach (range(1, PreviewPreset::SAMPLE_SIZE + 3) as $number) {
            $this->listing("offer-{$number}", ['workMode' => ListingWorkMode::Remote]);
        }

        $preview = app(PreviewPreset::class)->forDocument($this->document());
        $again = app(PreviewPreset::class)->forDocument($this->document());

        $this->assertCount(PreviewPreset::SAMPLE_SIZE, $preview->includedSamples);
        $this->assertSame(PreviewPreset::SAMPLE_SIZE + 3, $preview->eligibleCount);
        $this->assertSame(
            array_map(static fn ($sample): string => $sample->listingId, $preview->includedSamples),
            array_map(static fn ($sample): string => $sample->listingId, $again->includedSamples),
        );
    }

    public function test_an_invalid_document_is_rejected_with_every_violation_of_its_shape(): void
    {
        try {
            app(PresetDocuments::class)->preview(['name' => '', 'roles' => ['backend'], 'bogus' => true]);
            $this->fail('A PresetDocumentRejected exception was expected.');
        } catch (PresetDocumentRejected $rejected) {
            $this->assertArrayHasKey('name', $rejected->violations);
            $this->assertArrayHasKey('bogus', $rejected->violations);
        }
    }

    public function test_a_code_that_is_not_in_the_taxonomy_is_rejected_by_name(): void
    {
        try {
            app(PresetDocuments::class)->preview($this->document(['roles' => ['no-such-role'], 'skills' => ['requiredAny' => ['no-such-skill']]]));
            $this->fail('A PresetDocumentRejected exception was expected.');
        } catch (PresetDocumentRejected $rejected) {
            $this->assertArrayHasKey('roles', $rejected->violations);
            $this->assertArrayHasKey('skills.requiredAny', $rejected->violations);
        }
    }

    public function test_the_preview_predicts_what_activation_then_stores(): void
    {
        $this->listing('remote-1', ['workMode' => ListingWorkMode::Remote]);
        $this->listing('hybrid-1');
        $this->listing('onsite-1', ['workMode' => ListingWorkMode::Onsite]);
        $this->listing('python-1', ['workMode' => ListingWorkMode::Remote, 'technologies' => []]);
        $preview = app(PreviewPreset::class)->forDocument($this->document());

        $version = app(CreatePreset::class)($this->admin->tenant_id, $this->admin->id, $this->document());
        app(ActivatePresetVersion::class)($version->presetId, $version->id);

        $stored = MatchEvaluationRecord::query()->where('preset_version_id', $version->id)->get();
        $this->assertSame($preview->evaluatedCount, $stored->count());
        $this->assertSame($preview->eligibleCount, $stored->where('eligible', true)->count());
        $this->assertSame(
            $stored->sortByDesc('score')->pluck('score')->values()->all(),
            collect([...$preview->includedSamples, ...$preview->excludedSamples])->map(static fn ($sample): int => $sample->result->score)->sortDesc()->values()->all(),
        );
    }

    public function test_the_batched_facts_equal_the_facts_read_one_snapshot_at_a_time(): void
    {
        foreach (range(1, 5) as $number) {
            $this->listing("offer-{$number}", ['workMode' => $number % 2 === 0 ? ListingWorkMode::Remote : ListingWorkMode::Onsite]);
        }
        $removed = $this->listing('gone-1');
        $removed->forceFill(['lifecycle_status' => LifecycleStatus::Removed])->save();
        $reader = app(SnapshotFactsReader::class);

        $batched = [];
        foreach ($reader->currentFactsChunks(2) as $chunk) {
            $this->assertLessThanOrEqual(2, count($chunk));
            array_push($batched, ...$chunk);
        }

        $single = [];
        foreach ($reader->currentSnapshotIdChunks(2) as $ids) {
            foreach ($ids as $id) {
                $single[] = $reader->find($id);
            }
        }

        $this->assertCount(5, $batched);
        $this->assertEquals($single, $batched);
    }
}

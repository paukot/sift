<?php

namespace Tests\Feature\Matching;

use App\Models\User;
use App\Modules\Deduplication\Application\AssignListingToCluster;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Listings\Application\Data\ObservedLocation;
use App\Modules\Listings\Application\Data\ObservedSalary;
use App\Modules\Listings\Application\Data\ObservedTechnology;
use App\Modules\Listings\Domain\ListingDiscovered;
use App\Modules\Listings\Domain\ListingSnapshotChanged;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Domain\SalaryPeriod;
use App\Modules\Listings\Domain\TaxBasis;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\BuildEvaluationInput;
use App\Modules\Matching\Application\Contracts\EvaluationScheduler;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Matching\Application\CreatePresetVersion;
use App\Modules\Matching\Application\Data\PresetVersion;
use App\Modules\Matching\Application\EvaluateSnapshots;
use App\Modules\Matching\Application\RecalculatePresetVersion;
use App\Modules\Matching\Domain\InputLocation;
use App\Modules\Matching\Domain\MatchingVersions;
use App\Modules\Matching\Domain\TermLevel;
use App\Modules\Matching\Infrastructure\Jobs\EvaluateSnapshotsJob;
use App\Modules\Matching\Infrastructure\Jobs\RecalculatePresetVersionJob;
use App\Modules\Matching\Infrastructure\Models\MatchEvaluationRecord;
use App\Shared\Queue\QueueName;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\RecordsListings;
use Tests\TestCase;

class EvaluationPipelineTest extends TestCase
{
    use RecordsListings, RefreshDatabase;

    private User $admin;

    private DateTimeImmutable $at;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->setUpListings();
        $this->admin = User::factory()->create();
        $this->at = new DateTimeImmutable('2026-12-15 12:00:00+00:00');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function document(array $overrides = []): array
    {
        return array_merge([
            'name' => 'PHP backend',
            'roles' => ['backend', 'fullstack'],
            'skills' => ['requiredAny' => ['php'], 'preferred' => ['laravel']],
            'seniority' => ['mid', 'senior'],
            'workModes' => ['remote', 'hybrid'],
            'contracts' => ['b2b'],
            'salaryFloors' => [['amount' => 20000, 'currency' => 'PLN', 'period' => 'month', 'taxBasis' => 'net_plus_vat', 'contract' => 'b2b']],
            'unknownPolicies' => ['salary' => 'penalize', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function activePreset(array $overrides = []): PresetVersion
    {
        $version = app(CreatePreset::class)($this->admin->tenant_id, $this->admin->id, $this->document($overrides));

        return app(ActivatePresetVersion::class)($version->presetId, $version->id);
    }

    /**
     * Records a listing and returns the id of its current snapshot.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function snapshotOf(array $overrides = []): string
    {
        return $this->newSnapshotOf($overrides);
    }

    /**
     * Records a listing in a run of its own, so an earlier snapshot of the same
     * listing is replaced, and returns the id of the snapshot it wrote.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function newSnapshotOf(array $overrides = []): string
    {
        $snapshotId = $this->record($this->newRun(), $overrides)->snapshotId;

        $this->assertNotNull($snapshotId);

        return $snapshotId;
    }

    private function rowCount(): int
    {
        return MatchEvaluationRecord::query()->count();
    }

    public function test_a_snapshot_is_evaluated_once_per_active_preset_and_a_repeat_writes_nothing(): void
    {
        $preset = $this->activePreset();
        $snapshotId = $this->snapshotOf();
        $evaluate = app(EvaluateSnapshots::class);

        $first = $evaluate([$snapshotId], null, $this->at);

        $this->assertSame([1, 0, 0], [$first->created, $first->duplicates, $first->skipped]);
        $this->assertSame(1, $this->rowCount());

        $row = MatchEvaluationRecord::query()->firstOrFail();
        $this->assertSame($snapshotId, $row->snapshot_id);
        $this->assertSame($preset->id, $row->preset_version_id);
        $this->assertTrue($row->eligible);
        $this->assertGreaterThan(0, $row->score);
        $this->assertSame(MatchingVersions::MATCHER, $row->matcher_version);
        $this->assertSame(MatchingVersions::RANKING, $row->ranking_version);
        $this->assertSame('core-1', $row->dictionary_version);
        $this->assertSame(64, strlen($row->input_hash));
        $this->assertSame($this->at->getTimestamp(), $row->evaluated_at->getTimestamp());
        $this->assertCount(8, $row->component_scores);
        $this->assertNotEmpty($row->evidence['reasons']);

        $second = $evaluate([$snapshotId], null, $this->at);

        $this->assertSame([0, 1, 0], [$second->created, $second->duplicates, $second->skipped]);
        $this->assertSame(1, $this->rowCount());
    }

    public function test_a_later_evaluation_time_is_a_new_evaluation_of_the_same_input(): void
    {
        $this->activePreset();
        $snapshotId = $this->snapshotOf();
        $evaluate = app(EvaluateSnapshots::class);

        $evaluate([$snapshotId], null, $this->at);
        $later = $evaluate([$snapshotId], null, $this->at->modify('+1 day'));

        $this->assertSame(1, $later->created);
        $this->assertSame(2, $this->rowCount());
    }

    public function test_an_ineligible_listing_is_stored_with_its_hard_failures(): void
    {
        $this->activePreset();
        $snapshotId = $this->snapshotOf(['workMode' => ListingWorkMode::Onsite]);

        app(EvaluateSnapshots::class)([$snapshotId], null, $this->at);

        $row = MatchEvaluationRecord::query()->firstOrFail();
        $this->assertFalse($row->eligible);
        $this->assertNotEmpty($row->hard_failures);
        $this->assertSame('hard_failure', $row->hard_failures[0]['severity']);
    }

    public function test_every_active_preset_gets_its_own_evaluation_and_disabled_ones_get_none(): void
    {
        $first = $this->activePreset();
        $second = $this->activePreset(['name' => 'Remote only', 'workModes' => ['remote']]);
        $draft = app(CreatePreset::class)($this->admin->tenant_id, $this->admin->id, $this->document(['name' => 'Draft']));
        $snapshotId = $this->snapshotOf();

        $outcome = app(EvaluateSnapshots::class)([$snapshotId], null, $this->at);

        $this->assertSame(2, $outcome->created);
        $this->assertEqualsCanonicalizing(
            [$first->id, $second->id],
            MatchEvaluationRecord::query()->pluck('preset_version_id')->all(),
        );
        $this->assertNotContains($draft->id, MatchEvaluationRecord::query()->pluck('preset_version_id')->all());
    }

    public function test_a_superseded_or_unknown_snapshot_is_skipped(): void
    {
        $this->activePreset();
        $old = $this->newSnapshotOf();
        $this->newSnapshotOf(['title' => 'Senior PHP Engineer', 'normalizedTitle' => 'senior php engineer']);

        $outcome = app(EvaluateSnapshots::class)([$old, (string) Str::uuid()], null, $this->at);

        $this->assertSame([0, 0, 2], [$outcome->created, $outcome->duplicates, $outcome->skipped]);
        $this->assertSame(0, $this->rowCount());
    }

    public function test_nothing_is_written_without_an_active_preset(): void
    {
        $snapshotId = $this->snapshotOf();

        $outcome = app(EvaluateSnapshots::class)([$snapshotId], null, $this->at);

        $this->assertSame([0, 0, 1], [$outcome->created, $outcome->duplicates, $outcome->skipped]);
        $this->assertSame(0, $this->rowCount());
    }

    public function test_a_new_preset_version_evaluates_without_touching_the_old_rows(): void
    {
        $first = $this->activePreset();
        $snapshotId = $this->snapshotOf();
        app(EvaluateSnapshots::class)([$snapshotId], null, $this->at);
        $before = MatchEvaluationRecord::query()->firstOrFail()->getAttributes();

        $second = app(CreatePresetVersion::class)($first->presetId, $this->admin->id, $this->document(['seniority' => ['junior']]));
        app(ActivatePresetVersion::class)($first->presetId, $second->id);

        $outcome = app(EvaluateSnapshots::class)([$snapshotId], $second->id, $this->at);

        $this->assertSame(1, $outcome->created);
        $this->assertSame(2, $this->rowCount());
        $this->assertSame($before, MatchEvaluationRecord::query()->whereKey($before['id'])->firstOrFail()->getAttributes());

        $newRow = MatchEvaluationRecord::query()->where('preset_version_id', $second->id)->firstOrFail();
        $this->assertFalse($newRow->eligible);
    }

    public function test_a_version_that_is_no_longer_active_is_skipped_after_a_rollback(): void
    {
        $first = $this->activePreset();
        $second = app(CreatePresetVersion::class)($first->presetId, $this->admin->id, $this->document(['seniority' => ['junior']]));
        app(ActivatePresetVersion::class)($first->presetId, $second->id);
        app(ActivatePresetVersion::class)($first->presetId, $first->id);
        $snapshotId = $this->snapshotOf();

        $outcome = app(EvaluateSnapshots::class)([$snapshotId], $second->id, $this->at);

        $this->assertSame([0, 0, 1], [$outcome->created, $outcome->duplicates, $outcome->skipped]);
    }

    public function test_the_input_hash_follows_the_snapshot_content(): void
    {
        $this->activePreset();
        $first = $this->newSnapshotOf();
        $second = $this->newSnapshotOf(['technologies' => [new ObservedTechnology('php', 'PHP')]]);

        $evaluate = app(EvaluateSnapshots::class);
        $evaluate([$first], null, $this->at);
        $evaluate([$second], null, $this->at);

        $this->assertSame(1, MatchEvaluationRecord::query()->where('snapshot_id', $second)->count());
        $this->assertSame(1, $this->rowCount());
        $this->assertSame($second, MatchEvaluationRecord::query()->firstOrFail()->snapshot_id);
    }

    public function test_the_input_is_built_from_stored_facts(): void
    {
        $snapshotId = $this->snapshotOf([
            'technologies' => [new ObservedTechnology('php-8', 'PHP 8.3'), new ObservedTechnology('laravel', 'Laravel')],
            'locations' => [
                new ObservedLocation('city', 'Warszawa', 'warszawa', 'PL', false),
                new ObservedLocation('remote', 'Zdalnie', 'remote', null, true),
                new ObservedLocation('unknown', 'Gdzieś', null, null, false),
            ],
            'languageCodes' => ['EN', 'pl'],
            'contractCodes' => ['b2b', 'employment'],
            'salaries' => [new ObservedSalary(2_000_000, 2_800_000, 'PLN', SalaryPeriod::Month, TaxBasis::NetPlusVat, true, 'b2b', 'B2B')],
        ]);

        $facts = app(SnapshotFactsReader::class)->find($snapshotId);
        $this->assertNotNull($facts);

        $input = app(BuildEvaluationInput::class)($facts);

        $this->assertSame($this->source->code, $input->sourceCode);
        $this->assertSame('backend', $input->roleCode);
        $this->assertSame('senior', $input->seniorityCode);
        $this->assertSame('hybrid', $input->workMode);
        $this->assertNull($input->officeDaysPerWeek);
        $this->assertSame(['b2b', 'employment'], $input->contractCodes);
        $this->assertSame(['en', 'pl'], $input->languageCodes);
        $this->assertSame('Acme Sp. z o.o.', $input->employerName);
        $this->assertEquals([new InputLocation('PL', false), new InputLocation(null, true)], $input->locations);

        $this->assertCount(1, $input->salaries);
        $this->assertSame([2_000_000, 2_800_000, 'PLN', 'month', 'net_plus_vat', 'b2b'], [
            $input->salaries[0]->minMinor,
            $input->salaries[0]->maxMinor,
            $input->salaries[0]->currency,
            $input->salaries[0]->period,
            $input->salaries[0]->taxBasis,
            $input->salaries[0]->contractCode,
        ]);

        $byCode = [];
        foreach ($input->terms as $term) {
            $byCode[$term->code] = $term;
        }

        $this->assertSame(TermLevel::Mentioned, $byCode['php-8']->level);
        $this->assertSame(['php'], $byCode['php-8']->ancestors);
        $this->assertTrue($byCode['php-8']->covers('php'));
        $this->assertTrue($byCode['laravel']->covers('laravel'));
        $this->assertSame(['php'], $byCode['laravel']->ancestors);
    }

    public function test_a_php_8_listing_satisfies_a_php_requirement_end_to_end(): void
    {
        $this->activePreset();
        $snapshotId = $this->snapshotOf(['technologies' => [new ObservedTechnology('php-8', 'PHP 8.3')]]);

        app(EvaluateSnapshots::class)([$snapshotId], null, $this->at);

        $row = MatchEvaluationRecord::query()->firstOrFail();
        $this->assertTrue($row->eligible);
        $this->assertSame([], $row->hard_failures);
    }

    public function test_discovering_a_listing_queues_an_evaluation_on_the_match_queue(): void
    {
        Queue::fake();
        $this->activePreset();

        $snapshotId = $this->snapshotOf();

        Queue::assertPushed(EvaluateSnapshotsJob::class, function (EvaluateSnapshotsJob $job) use ($snapshotId): bool {
            return $job->snapshotIds === [$snapshotId]
                && $job->presetVersionId === null
                && $job->queue === QueueName::Match->value
                && $job->evaluatedAt === $this->clock->now()->toDateTimeImmutable()->format(DATE_ATOM);
        });
    }

    public function test_a_changed_listing_queues_an_evaluation_of_the_new_snapshot(): void
    {
        $first = $this->newSnapshotOf();
        Queue::fake();

        $second = $this->newSnapshotOf(['title' => 'Senior PHP Engineer', 'normalizedTitle' => 'senior php engineer']);

        $this->assertNotSame($first, $second);
        Queue::assertPushed(EvaluateSnapshotsJob::class, fn (EvaluateSnapshotsJob $job): bool => $job->snapshotIds === [$second]);
        Queue::assertPushed(EvaluateSnapshotsJob::class, 1);
    }

    public function test_an_unchanged_listing_queues_nothing(): void
    {
        $this->record($this->newRun());
        Queue::fake();

        $this->record($this->newRun());

        Queue::assertNothingPushed();
    }

    public function test_the_events_reach_the_listener_with_their_snapshot_ids(): void
    {
        Queue::fake();
        // Real ids are UUIDs, and other listeners of the same event look them up.
        [$first, $second] = [(string) Str::uuid7(), (string) Str::uuid7()];

        Event::dispatch(new ListingDiscovered('l', 's', $first, 'r', 'h', 'content-1', 'core-3', 'facets-1'));
        Event::dispatch(new ListingSnapshotChanged('l', 's', $first, $second, 2, 'r', 'h', 'content-1', 'core-3', 'facets-1', true));

        Queue::assertPushed(EvaluateSnapshotsJob::class, fn (EvaluateSnapshotsJob $job): bool => $job->snapshotIds === [$first]);
        Queue::assertPushed(EvaluateSnapshotsJob::class, fn (EvaluateSnapshotsJob $job): bool => $job->snapshotIds === [$second]);
    }

    public function test_activating_a_version_queues_a_recalculation(): void
    {
        Queue::fake();

        $version = $this->activePreset();

        Queue::assertPushed(RecalculatePresetVersionJob::class, fn (RecalculatePresetVersionJob $job): bool => $job->presetVersionId === $version->id
            && $job->queue === QueueName::Match->value);
    }

    public function test_recalculation_schedules_every_current_snapshot_of_a_live_listing_in_chunks(): void
    {
        $run = $this->newRun();
        $ids = [];

        foreach (range(1, 5) as $number) {
            $ids[] = $this->record($run, [
                'externalId' => 'offer-'.$number,
                'canonicalUrl' => 'https://jobs.example.test/offers/offer-'.$number,
            ])->snapshotId;
        }

        $removed = SourceListing::query()->where('external_id', 'offer-5')->firstOrFail();
        $removed->forceFill(['lifecycle_status' => 'removed'])->save();

        $scheduled = [];
        $this->app->instance(EvaluationScheduler::class, new class($scheduled) implements EvaluationScheduler
        {
            /** @param list<array{list<string>, ?string}> $calls */
            public function __construct(public array &$calls) {}

            public function evaluateSnapshots(array $snapshotIds, ?string $presetVersionId, DateTimeImmutable $evaluatedAt, bool $notify = true): void
            {
                $this->calls[] = [$snapshotIds, $presetVersionId];
            }

            public function recalculatePresetVersion(string $presetVersionId, DateTimeImmutable $evaluatedAt): void {}
        });

        $count = app(RecalculatePresetVersion::class)('version-x', $this->at);

        $this->assertSame(4, $count);
        $flattened = array_merge(...array_map(static fn (array $call): array => $call[0], $scheduled));
        $this->assertEqualsCanonicalizing(array_slice($ids, 0, 4), $flattened);
        $this->assertSame(['version-x'], array_values(array_unique(array_map(static fn (array $call): ?string => $call[1], $scheduled))));
    }

    public function test_the_jobs_do_the_work_when_they_run(): void
    {
        $preset = $this->activePreset();
        $snapshotId = $this->snapshotOf();
        Queue::fake();

        $job = new EvaluateSnapshotsJob([$snapshotId], null, $this->at->format(DATE_ATOM), (string) Str::uuid());
        $job->handle(app(EvaluateSnapshots::class));
        $job->handle(app(EvaluateSnapshots::class));

        $this->assertSame(1, $this->rowCount());
        $this->assertSame($preset->id, MatchEvaluationRecord::query()->firstOrFail()->preset_version_id);

        $recalculate = new RecalculatePresetVersionJob($preset->id, $this->at->modify('+1 day')->format(DATE_ATOM), (string) Str::uuid());
        $recalculate->handle(app(RecalculatePresetVersion::class));

        Queue::assertPushed(EvaluateSnapshotsJob::class, fn (EvaluateSnapshotsJob $queued): bool => $queued->snapshotIds === [$snapshotId] && $queued->presetVersionId === $preset->id);
    }

    public function test_evaluations_are_append_only_except_for_the_cluster_assignment(): void
    {
        $this->activePreset();
        $snapshotId = $this->snapshotOf();
        app(EvaluateSnapshots::class)([$snapshotId], null, $this->at);
        $row = MatchEvaluationRecord::query()->firstOrFail();

        try {
            DB::transaction(static fn (): int => MatchEvaluationRecord::query()->whereKey($row->id)->update(['score' => 1]));
            $this->fail('A score update should be refused.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }

        $this->assertSame(1, MatchEvaluationRecord::query()->whereKey($row->id)->update(['cluster_id' => JobClusterRecord::factory()->create()->id]));
    }

    public function test_evaluations_cannot_be_deleted(): void
    {
        $this->activePreset();
        $snapshotId = $this->snapshotOf();
        app(EvaluateSnapshots::class)([$snapshotId], null, $this->at);

        $this->expectException(QueryException::class);

        MatchEvaluationRecord::query()->delete();
    }

    public function test_the_database_refuses_a_second_row_with_the_same_input_hash(): void
    {
        $existing = MatchEvaluationRecord::factory()->create();

        $this->expectException(QueryException::class);

        MatchEvaluationRecord::factory()->create(['input_hash' => $existing->input_hash]);
    }

    public function test_an_evaluation_made_before_the_cluster_exists_follows_the_listing_into_it(): void
    {
        $this->activePreset();
        $snapshotId = $this->snapshotOf();
        app(EvaluateSnapshots::class)([$snapshotId], null, $this->at);
        $row = MatchEvaluationRecord::query()->firstOrFail();
        $this->assertNull($row->cluster_id);

        $assignment = app(AssignListingToCluster::class)($row->source_listing_id);

        $this->assertNotNull($assignment);
        $this->assertSame($assignment->clusterId, $row->refresh()->cluster_id);
    }

    public function test_an_evaluation_made_after_the_cluster_exists_carries_it(): void
    {
        $this->activePreset();
        $snapshotId = $this->snapshotOf();
        $listingId = SourceListing::query()->firstOrFail()->id;
        $assignment = app(AssignListingToCluster::class)($listingId);
        $this->assertNotNull($assignment);

        app(EvaluateSnapshots::class)([$snapshotId], null, $this->at);

        $this->assertSame($assignment->clusterId, MatchEvaluationRecord::query()->firstOrFail()->cluster_id);
    }
}

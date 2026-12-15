<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterMemberRecord;
use App\Modules\Listings\Application\Contracts\SnapshotFactsReader;
use App\Modules\Listings\Application\Data\ObservedTechnology;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\BuildEvaluationInput;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Matching\Application\Data\FeedCriteria;
use App\Modules\Matching\Application\Data\PresetVersion;
use App\Modules\Matching\Application\EvaluateSnapshots;
use App\Modules\Matching\Application\FeedQuery;
use App\Modules\Matching\Application\PreviewPreset;
use App\Modules\Matching\Domain\PresetEvaluator;
use App\Modules\Matching\Domain\ReasonCode;
use App\Modules\Matching\Infrastructure\Models\ClusterFeedItemRecord;
use App\Modules\Matching\Infrastructure\Models\MatchEvaluationRecord;
use App\Modules\Matching\Presentation\Http\ReasonPresenter;
use App\Modules\Summaries\Application\Contracts\SummaryProvider;
use App\Modules\Summaries\Domain\SummaryProviderNotConfigured;
use App\Modules\Workflow\Infrastructure\Models\UserJobStateEventRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\Support\RecordsListings;
use Tests\TestCase;

/**
 * Phase 3 exit gate (docs/10, section 6): given the same snapshot and preset
 * version, evaluation is deterministic; the owner can explain every inclusion
 * and exclusion; and job state is managed without Gemini.
 *
 * Nothing is faked. Listings are recorded through the real ingestion use case,
 * the synchronous test queue runs the evaluation, clustering and feed
 * projection that recording triggers, and the owner then reads and changes the
 * result through the same pages and routes the browser uses.
 */
class Phase3ExitGateTest extends TestCase
{
    use RecordsListings, RefreshDatabase;

    private const OWNER_EMAIL = 'owner@sift.test';

    /** The four vacancies the scenario records, by external id. */
    private const REMOTE_LARAVEL = 'remote-laravel';

    private const HYBRID_PHP = 'hybrid-php';

    private const ONSITE_PHP = 'onsite-php';

    private const JAVA_ONLY = 'java-only';

    private User $owner;

    private PresetVersion $version;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->setUpListings();
        config(['sift.owner.email' => self::OWNER_EMAIL, 'sift.fakes.gemini' => false]);
        Http::fake();
        $this->owner = User::factory()->owner()->create(['email' => self::OWNER_EMAIL]);
        $this->actingAs($this->owner);

        $created = app(CreatePreset::class)($this->owner->tenant_id, $this->owner->id, [
            'name' => 'PHP backend',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php'], 'preferred' => ['laravel']],
            'workModes' => ['remote', 'hybrid'],
            'eligibilityThreshold' => 50,
            'notificationThreshold' => 60,
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ]);
        $this->version = app(ActivatePresetVersion::class)($created->presetId, $created->id);

        $run = $this->newRun();
        $this->record($run, $this->offer(self::REMOTE_LARAVEL, ListingWorkMode::Remote, ['php' => 'PHP', 'laravel' => 'Laravel']));
        $this->record($run, $this->offer(self::HYBRID_PHP, ListingWorkMode::Hybrid, ['php' => 'PHP']));
        $this->record($run, $this->offer(self::ONSITE_PHP, ListingWorkMode::Onsite, ['php' => 'PHP', 'laravel' => 'Laravel']));
        $this->record($run, $this->offer(self::JAVA_ONLY, ListingWorkMode::Remote, ['java' => 'Java']));
    }

    /**
     * @param  array<string, string>  $technologies  canonical code => display name
     * @return array<string, mixed>
     */
    private function offer(string $externalId, ListingWorkMode $mode, array $technologies): array
    {
        return [
            'externalId' => $externalId,
            'canonicalUrl' => 'https://jobs.example.test/offers/'.$externalId,
            'title' => 'Developer '.$externalId,
            'workMode' => $mode,
            'technologies' => array_map(
                static fn (string $code, string $name): ObservedTechnology => new ObservedTechnology($code, $name, 95),
                array_keys($technologies),
                array_values($technologies),
            ),
        ];
    }

    private function evaluationOf(string $externalId): MatchEvaluationRecord
    {
        return MatchEvaluationRecord::query()
            ->where('source_listing_id', SourceListing::query()->where('external_id', $externalId)->sole()->id)
            ->sole();
    }

    private function clusterOf(string $externalId): string
    {
        return JobClusterMemberRecord::query()->where('source_listing_id', $this->evaluationOf($externalId)->source_listing_id)->sole()->cluster_id;
    }

    /**
     * @return list<string>
     */
    private function feedClusterIds(): array
    {
        $ids = [];
        $cursor = null;

        do {
            $page = app(FeedQuery::class)($this->owner->id, new FeedCriteria, $cursor, 25);
            array_push($ids, ...array_map(static fn ($item): string => $item->clusterId, $page->items));
            $cursor = $page->nextCursor;
        } while ($cursor !== null);

        return $ids;
    }

    public function test_the_same_snapshot_and_preset_version_evaluate_to_the_same_bytes_every_time(): void
    {
        $facts = app(SnapshotFactsReader::class);
        $buildInput = app(BuildEvaluationInput::class);
        $evaluator = app(PresetEvaluator::class);

        foreach ([self::REMOTE_LARAVEL, self::HYBRID_PHP, self::ONSITE_PHP, self::JAVA_ONLY] as $externalId) {
            $stored = $this->evaluationOf($externalId);
            $at = $stored->evaluated_at->toDateTimeImmutable();
            $snapshot = $facts->find($stored->snapshot_id);
            $this->assertNotNull($snapshot);

            $first = $evaluator->evaluate($this->version->configuration, $buildInput($snapshot), $at);
            $second = $evaluator->evaluate($this->version->configuration, $buildInput($facts->find($stored->snapshot_id) ?? $snapshot), $at);

            $this->assertSame($first->canonicalJson(), $second->canonicalJson(), $externalId);
            $this->assertSame($first->eligible, $stored->eligible, $externalId);
            $this->assertSame($first->score, $stored->score, $externalId);
            $this->assertEquals($first->toArray()['components'], $stored->component_scores, $externalId);
            $this->assertEquals($first->toArray()['reasons'], $stored->evidence['reasons'], $externalId);
            $this->assertEquals($first->toArray()['adjustments'], $stored->evidence['adjustments'], $externalId);
        }
    }

    public function test_evaluating_the_same_snapshots_again_at_the_same_time_stores_nothing_new(): void
    {
        $before = MatchEvaluationRecord::query()->orderBy('id')->get()->map(static fn (MatchEvaluationRecord $row): array => $row->getAttributes())->all();
        $this->assertCount(4, $before);

        foreach (MatchEvaluationRecord::query()->get() as $row) {
            $outcome = app(EvaluateSnapshots::class)([$row->snapshot_id], $this->version->id, $row->evaluated_at->toDateTimeImmutable());

            $this->assertSame([0, 1, 0], [$outcome->created, $outcome->duplicates, $outcome->skipped]);
        }

        $after = MatchEvaluationRecord::query()->orderBy('id')->get()->map(static fn (MatchEvaluationRecord $row): array => $row->getAttributes())->all();
        $this->assertSame($before, $after);
    }

    public function test_the_preview_of_the_stored_version_predicts_exactly_what_the_pipeline_stored(): void
    {
        $preview = app(PreviewPreset::class)->forVersion($this->version->id);

        $this->assertSame(4, $preview->evaluatedCount);
        $this->assertSame(MatchEvaluationRecord::query()->where('eligible', true)->count(), $preview->eligibleCount);
        $this->assertSame(MatchEvaluationRecord::query()->where('eligible', false)->count(), $preview->excludedCount);
        $this->assertSame(['WORK_MODE_MISMATCH' => 1, 'REQUIRED_SKILL_MISSING' => 1], $preview->exclusionsByReason);

        foreach ($preview->includedSamples as $sample) {
            $this->assertSame($this->evaluationScore($sample->listingId), $sample->result->score);
        }
    }

    private function evaluationScore(string $listingId): int
    {
        return (int) MatchEvaluationRecord::query()->where('source_listing_id', $listingId)->value('score');
    }

    public function test_the_feed_order_is_the_same_on_every_read_and_after_a_full_rebuild(): void
    {
        $remote = $this->clusterOf(self::REMOTE_LARAVEL);
        $hybrid = $this->clusterOf(self::HYBRID_PHP);

        $first = $this->feedClusterIds();

        $this->assertSame([$remote, $hybrid], $first, 'the Laravel listing scores higher than the plain PHP one');
        $this->assertSame($first, $this->feedClusterIds());

        $rows = ClusterFeedItemRecord::query()->orderBy('cluster_id')->get()->map(static fn (ClusterFeedItemRecord $row): array => [$row->cluster_id, $row->score, $row->best_evaluation_id, $row->workflow_status])->all();
        $this->assertSame(0, Artisan::call('feed:rebuild'));

        $this->assertSame($first, $this->feedClusterIds());
        $this->assertSame($rows, ClusterFeedItemRecord::query()->orderBy('cluster_id')->get()->map(static fn (ClusterFeedItemRecord $row): array => [$row->cluster_id, $row->score, $row->best_evaluation_id, $row->workflow_status])->all());
    }

    /**
     * The page must show the stored decision: the same reasons, in the same
     * order, with their stored code, severity and component.
     */
    private function explaining(AssertableInertia $page, MatchEvaluationRecord $stored): AssertableInertia
    {
        $reasons = array_values($stored->evidence['reasons']);
        $page->has('explanations.0.evaluations.0.reasons', count($reasons));

        foreach ($reasons as $index => $reason) {
            $path = "explanations.0.evaluations.0.reasons.{$index}";
            $page->where("{$path}.code", $reason['code'])
                ->where("{$path}.severity", $reason['severity'])
                ->where("{$path}.component", $reason['component'])
                ->where("{$path}.label", static fn (string $label): bool => $label !== '' && $label !== $reason['code']);
        }

        return $page;
    }

    /**
     * @return list<string> the codes of the stored reasons
     */
    private function reasonCodesOf(MatchEvaluationRecord $stored): array
    {
        return array_values(array_map(static fn (array $reason): string => (string) $reason['code'], $stored->evidence['reasons']));
    }

    public function test_every_inclusion_is_explained_by_the_evidence_that_earned_it(): void
    {
        $stored = $this->evaluationOf(self::REMOTE_LARAVEL);

        $this->assertTrue($stored->eligible);
        foreach (['REQUIRED_SKILL_MATCH', 'PREFERRED_SKILL_MATCH', 'WORK_MODE_MATCH'] as $code) {
            $this->assertContains($code, $this->reasonCodesOf($stored));
        }

        foreach ($stored->evidence['reasons'] as $reason) {
            if ($reason['code'] === 'REQUIRED_SKILL_MATCH') {
                $this->assertNotSame([], $reason['evidence'], 'a match names the terms that matched');
            }
        }

        $this->get(route('clusters.show', $this->clusterOf(self::REMOTE_LARAVEL)))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $this->explaining($page
                ->component('Clusters/Show')
                ->where('feed.score', $stored->score)
                ->where('explanations.0.presetName', 'PHP backend')
                ->where('explanations.0.status', 'selected')
                ->where('explanations.0.evaluations.0.eligible', true)
                ->where('explanations.0.evaluations.0.decidedFeed', true)
                ->where('explanations.0.evaluations.0.componentPoints', fn (int $points): bool => $points > 0), $stored));
    }

    public function test_every_exclusion_is_explained_by_a_named_hard_failure(): void
    {
        $expected = [
            self::ONSITE_PHP => 'WORK_MODE_MISMATCH',
            self::JAVA_ONLY => 'REQUIRED_SKILL_MISSING',
        ];

        foreach ($expected as $externalId => $code) {
            $stored = $this->evaluationOf($externalId);
            $failureCodes = array_map(static fn (array $failure): string => (string) $failure['code'], $stored->hard_failures);

            $this->assertFalse($stored->eligible, $externalId);
            $this->assertContains($code, $failureCodes, $externalId);

            foreach ($stored->hard_failures as $failure) {
                $this->assertNotSame([], $failure['evidence'], $externalId.': '.$failure['code'].' names what failed');
            }

            $this->get(route('clusters.show', $this->clusterOf($externalId)))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $this->explaining($page
                    ->where('feed', null)
                    ->where('explanations.0.status', 'excluded')
                    ->where('explanations.0.evaluations.0.eligible', false), $stored));
        }

        $this->assertNotContains($this->clusterOf(self::ONSITE_PHP), $this->feedClusterIds());
        $this->assertNotContains($this->clusterOf(self::JAVA_ONLY), $this->feedClusterIds());
    }

    public function test_the_score_shown_is_the_sum_of_the_components_and_adjustments_listed(): void
    {
        foreach ([self::REMOTE_LARAVEL, self::HYBRID_PHP] as $externalId) {
            $stored = $this->evaluationOf($externalId);

            $this->get(route('clusters.show', $this->clusterOf($externalId)))
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->where('explanations.0.evaluations.0.score', $stored->score)
                    ->where('explanations.0.evaluations.0.componentPoints', fn (int $points): bool => $points + $this->adjustmentPointsOf($stored) === $stored->score));
        }
    }

    private function adjustmentPointsOf(MatchEvaluationRecord $stored): int
    {
        return (int) array_sum(array_map(static fn (array $adjustment): int => (int) ($adjustment['points'] ?? 0), $stored->evidence['adjustments']));
    }

    public function test_every_reason_code_the_evaluator_can_emit_has_a_readable_label(): void
    {
        foreach (ReasonCode::cases() as $code) {
            $label = app(ReasonPresenter::class)->label($code->value);

            $this->assertNotSame('', $label, $code->value);
            $this->assertNotSame($code->value, $label, $code->value);
            $this->assertDoesNotMatchRegularExpression('/[_A-Z]{2,}/', $label, $code->value);
        }
    }

    public function test_job_state_is_managed_end_to_end_without_gemini(): void
    {
        $this->assertThrows(
            static fn (): SummaryProvider => app(SummaryProvider::class),
            SummaryProviderNotConfigured::class,
        );

        $remote = $this->clusterOf(self::REMOTE_LARAVEL);
        $hybrid = $this->clusterOf(self::HYBRID_PHP);

        $this->post(route('workflow.status', $remote), ['status' => 'saved', 'reason' => 'Good stack'])->assertSessionHas('success');
        $this->post(route('workflow.status', $remote), ['status' => 'applied', 'applied_on' => '2026-12-10'])->assertSessionHas('success');
        $this->post(route('workflow.notes.store', $remote), ['body' => "Sent the CV.\nAsk about the on-call rota."])->assertSessionHas('success');
        $this->post(route('workflow.tags.store', $remote), ['name' => 'Laravel'])->assertSessionHas('success');
        $this->put(route('workflow.follow-up', $remote), ['follow_up_on' => '2026-12-20', 'next_action' => 'Chase the recruiter'])->assertSessionHas('success');

        $this->get(route('clusters.show', $remote))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('workflow.status', 'applied')
            ->where('workflow.followUpOn', '2026-12-20')
            ->where('workflow.nextAction', 'Chase the recruiter')
            ->where('workflow.events.0.to', 'applied')
            ->where('workflow.events.0.from', 'saved')
            ->where('workflow.events.1.to', 'saved')
            ->where('workflow.events.1.from', 'new')
            ->where('workflow.notes.0.body', "Sent the CV.\nAsk about the on-call rota.")
            ->where('workflow.tags.0.name', 'Laravel'));

        $this->post(route('workflow.bulk'), ['action' => 'dismiss', 'clusters' => [$hybrid]])->assertSessionHas('success');
        $this->get(route('feed.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('items', 1)
            ->where('items.0.urls.show', route('clusters.show', $remote, absolute: false)));

        $this->post(route('workflow.restore', $hybrid))->assertSessionHas('success');
        $this->get(route('feed.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('items', 2)
            ->where('items.0.urls.show', route('clusters.show', $remote, absolute: false))
            ->where('items.1.urls.show', route('clusters.show', $hybrid, absolute: false)));
        $this->assertSame(['manual', 'manual', 'bulk', 'restore'], UserJobStateEventRecord::query()->orderBy('sequence')->pluck('origin')->all());

        Http::assertNothingSent();
    }

    public function test_the_whole_gate_scenario_never_reached_the_network(): void
    {
        $this->get(route('feed.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('items', 2));
        $this->get(route('presets.show', $this->version->presetId))->assertOk();

        Http::assertNothingSent();
    }
}

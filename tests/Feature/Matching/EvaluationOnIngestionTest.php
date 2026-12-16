<?php

namespace Tests\Feature\Matching;

use App\Models\User;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterMemberRecord;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Matching\Application\Data\PresetVersion;
use App\Modules\Matching\Infrastructure\Models\MatchEvaluationRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\RecordsListings;
use Tests\TestCase;

/**
 * The real path with the synchronous test queue: recording a listing queues
 * an evaluation that runs, and activating a preset recalculates what is
 * already stored. Nothing is faked.
 */
class EvaluationOnIngestionTest extends TestCase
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

    private function activate(string $name = 'PHP backend'): PresetVersion
    {
        $version = app(CreatePreset::class)($this->admin->tenant_id, $this->admin->id, [
            'name' => $name,
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php']],
            'workModes' => ['remote', 'hybrid'],
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ]);

        return app(ActivatePresetVersion::class)($version->presetId, $version->id);
    }

    public function test_recording_a_listing_stores_its_evaluation(): void
    {
        $preset = $this->activate();

        $recorded = $this->record($this->newRun());

        $row = MatchEvaluationRecord::query()->firstOrFail();
        $this->assertSame($recorded->snapshotId, $row->snapshot_id);
        $this->assertSame($preset->id, $row->preset_version_id);
        $this->assertTrue($row->eligible);
        $this->assertSame($this->clock->now()->getTimestamp(), $row->evaluated_at->getTimestamp());
    }

    public function test_observing_an_unchanged_listing_again_stores_nothing_new(): void
    {
        $this->activate();
        $this->record($this->newRun());

        $this->record($this->newRun());

        $this->assertSame(1, MatchEvaluationRecord::query()->count());
    }

    public function test_a_changed_listing_adds_an_evaluation_and_keeps_the_old_one(): void
    {
        $this->activate();
        $first = $this->record($this->newRun())->snapshotId;
        $before = MatchEvaluationRecord::query()->firstOrFail()->getAttributes();

        $this->clock->travelTo('2026-12-12 12:00:00');
        $second = $this->record($this->newRun(), ['workMode' => ListingWorkMode::Onsite], observedAt: '2026-12-12 12:00:00')->snapshotId;

        $this->assertNotSame($first, $second);
        $this->assertSame(2, MatchEvaluationRecord::query()->count());
        $this->assertSame($before, MatchEvaluationRecord::query()->where('snapshot_id', $first)->firstOrFail()->getAttributes());
        $this->assertFalse(MatchEvaluationRecord::query()->where('snapshot_id', $second)->firstOrFail()->eligible);
    }

    public function test_activating_a_preset_evaluates_the_listings_already_stored(): void
    {
        $run = $this->newRun();
        $this->record($run);
        $this->record($run, ['externalId' => 'offer-2', 'canonicalUrl' => 'https://jobs.example.test/offers/offer-2']);
        $this->assertSame(0, MatchEvaluationRecord::query()->count());

        $preset = $this->activate();

        $this->assertSame(2, MatchEvaluationRecord::query()->where('preset_version_id', $preset->id)->count());
    }

    public function test_an_evaluation_points_at_the_cluster_of_its_listing(): void
    {
        $this->activate();

        $this->record($this->newRun());

        $clusterId = JobClusterMemberRecord::query()->firstOrFail()->cluster_id;
        $this->assertSame($clusterId, MatchEvaluationRecord::query()->firstOrFail()->cluster_id);
    }

    public function test_a_later_evaluation_of_a_clustered_listing_gets_the_cluster_at_once(): void
    {
        $this->activate();
        $this->record($this->newRun());
        $clusterId = JobClusterMemberRecord::query()->firstOrFail()->cluster_id;

        $this->clock->travelTo('2026-12-12 12:00:00');
        $this->record($this->newRun(), ['workMode' => ListingWorkMode::Remote], observedAt: '2026-12-12 12:00:00');

        $this->assertSame(2, MatchEvaluationRecord::query()->count());
        $this->assertSame([$clusterId], MatchEvaluationRecord::query()->pluck('cluster_id')->unique()->values()->all());
    }
}

<?php

namespace Tests\Feature\Matching;

use App\Models\User;
use App\Modules\Deduplication\Application\AssignListingToCluster;
use App\Modules\Deduplication\Application\SyncClusterActivity;
use App\Modules\Deduplication\Domain\DecisionType;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterMemberRecord;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Listings\Application\Data\ObservedTechnology;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Matching\Application\CreatePresetVersion;
use App\Modules\Matching\Application\Data\PresetVersion;
use App\Modules\Matching\Application\EvaluateSnapshots;
use App\Modules\Matching\Application\ProjectFeed;
use App\Modules\Matching\Domain\MatchingVersions;
use App\Modules\Matching\Infrastructure\Models\ClusterFeedItemRecord;
use App\Modules\Matching\Infrastructure\Models\MatchEvaluationRecord;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Shared\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Tests\Support\RecordsListings;
use Tests\Support\RunsArtisanCommands;
use Tests\TestCase;

/**
 * The feed projection on the real path with the synchronous test queue:
 * recording a listing evaluates it, clusters it and projects it.
 */
class FeedProjectionTest extends TestCase
{
    use RecordsListings, RefreshDatabase, RunsArtisanCommands;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->setUpListings();
        $this->owner = User::factory()->create();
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
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function activate(array $overrides = [], ?User $owner = null, int $priority = 100): PresetVersion
    {
        $owner ??= $this->owner;
        $version = app(CreatePreset::class)($owner->tenant_id, $owner->id, $this->document($overrides), priority: $priority);

        return app(ActivatePresetVersion::class)($version->presetId, $version->id);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function listing(string $externalId, array $overrides = []): void
    {
        $this->record($this->newRun(), ['externalId' => $externalId, 'canonicalUrl' => 'https://jobs.example.test/'.$externalId, ...$overrides]);
    }

    /**
     * @return list<array<string, mixed>> rows without their ids and projection time, in a stable order
     */
    private function rows(): array
    {
        $rows = ClusterFeedItemRecord::query()->orderBy('user_id')->orderBy('cluster_id')->get();

        return array_values($rows->map(static function (ClusterFeedItemRecord $row): array {
            $attributes = $row->getAttributes();
            unset($attributes['id'], $attributes['projected_at']);

            return $attributes;
        })->all());
    }

    public function test_a_matching_listing_appears_in_the_feed_with_its_display_columns(): void
    {
        $preset = $this->activate();

        $this->listing('offer-1');

        $row = ClusterFeedItemRecord::query()->firstOrFail();
        $listing = SourceListing::query()->firstOrFail();

        $this->assertSame($this->owner->id, $row->user_id);
        $this->assertSame($listing->id, $row->representative_listing_id);
        $this->assertSame($listing->current_snapshot_id, $row->representative_snapshot_id);
        $this->assertSame($preset->presetId, $row->preset_id);
        $this->assertSame($preset->id, $row->preset_version_id);
        $this->assertSame('PHP backend', $row->preset_name);
        $this->assertGreaterThan(0, $row->score);
        $this->assertSame('Senior PHP Developer', $row->title);
        $this->assertSame('Acme Sp. z o.o.', $row->employer_name);
        $this->assertSame('backend', $row->role_code);
        $this->assertSame('senior', $row->seniority_code);
        $this->assertSame('hybrid', $row->work_mode);
        $this->assertTrue($row->has_salary);
        $this->assertSame(2_800_000, $row->salary_max_minor);
        $this->assertSame('PLN', $row->salary_currency);
        $this->assertSame('month', $row->salary_period);
        $this->assertSame(['laravel', 'php'], $row->technologies);
        $this->assertSame(1, $row->source_count);
        $this->assertSame([$this->source->code], $row->source_codes);
        $this->assertSame('active', $row->cluster_status);
        $this->assertSame('new', $row->workflow_status);
        $this->assertSame(MatchingVersions::FEED_PROJECTION, $row->projection_version);
        $this->assertSame('2026-12-10 08:00:00', $row->published_at?->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-11 12:00:00', $row->first_seen_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_an_ineligible_listing_or_a_listing_without_an_active_preset_has_no_row(): void
    {
        $this->listing('before-any-preset');
        $this->assertSame(0, ClusterFeedItemRecord::query()->count());

        $this->activate();
        $this->listing('onsite', ['workMode' => ListingWorkMode::Onsite]);

        $this->assertSame(1, ClusterFeedItemRecord::query()->count());
        $this->assertSame('Senior PHP Developer', ClusterFeedItemRecord::query()->firstOrFail()->title);
    }

    public function test_activating_a_preset_projects_the_listings_already_stored(): void
    {
        $this->listing('offer-1');
        $this->listing('offer-2');

        $this->activate();

        $this->assertSame(2, ClusterFeedItemRecord::query()->count());
    }

    public function test_the_best_scoring_preset_represents_the_cluster(): void
    {
        $strict = $this->activate(['name' => 'Strict', 'skills' => ['requiredAny' => ['php'], 'preferred' => ['postgresql', 'redis']]], priority: 1);
        $loose = $this->activate(['name' => 'Loose'], priority: 100);

        $this->listing('offer-1');

        $scores = [
            'strict' => (int) MatchEvaluationRecord::query()->where('preset_version_id', $strict->id)->value('score'),
            'loose' => (int) MatchEvaluationRecord::query()->where('preset_version_id', $loose->id)->value('score'),
        ];
        $row = ClusterFeedItemRecord::query()->firstOrFail();

        $this->assertGreaterThan($scores['strict'], $scores['loose']);
        $this->assertSame(1, ClusterFeedItemRecord::query()->count());
        $this->assertSame($loose->presetId, $row->preset_id);
        $this->assertSame($scores['loose'], $row->score);
    }

    public function test_a_score_tie_goes_to_the_preset_with_the_lower_priority_number(): void
    {
        $this->activate(['name' => 'Second'], priority: 100);
        $first = $this->activate(['name' => 'First'], priority: 5);

        $this->listing('offer-1');

        $this->assertSame(1, ClusterFeedItemRecord::query()->count());
        $this->assertSame($first->presetId, ClusterFeedItemRecord::query()->firstOrFail()->preset_id);
    }

    public function test_each_user_gets_a_row_from_their_own_presets_only(): void
    {
        $other = User::factory()->create();
        $this->activate();
        $this->activate(['name' => 'Other user preset'], owner: $other);

        $this->listing('offer-1');

        $this->assertEqualsCanonicalizing([$this->owner->id, $other->id], ClusterFeedItemRecord::query()->pluck('user_id')->all());
        $this->assertSame('Other user preset', ClusterFeedItemRecord::query()->where('user_id', $other->id)->firstOrFail()->preset_name);
    }

    public function test_the_workflow_status_survives_a_rebuild(): void
    {
        $this->activate();
        $this->listing('offer-1');
        ClusterFeedItemRecord::query()->update(['workflow_status' => 'saved']);

        $this->command('feed:rebuild')->assertSuccessful();

        $this->assertSame('saved', ClusterFeedItemRecord::query()->firstOrFail()->workflow_status);
    }

    public function test_rebuilding_is_idempotent_and_keeps_the_row_ids(): void
    {
        $this->activate();
        $this->listing('offer-1');
        $ids = ClusterFeedItemRecord::query()->pluck('id')->all();
        $before = $this->rows();

        app(ProjectFeed::class)->rebuildAll();
        app(ProjectFeed::class)->rebuildAll();

        $this->assertSame($ids, ClusterFeedItemRecord::query()->pluck('id')->all());
        $this->assertSame($before, $this->rows());
    }

    public function test_a_full_rebuild_equals_what_the_incremental_updates_produced(): void
    {
        $this->activate(['name' => 'One']);
        $this->activate(['name' => 'Two', 'skills' => ['requiredAny' => ['php'], 'preferred' => ['redis']]], priority: 20);
        $this->listing('offer-1');
        $this->listing('offer-2', ['technologies' => [new ObservedTechnology('php', 'PHP')]]);
        $this->listing('offer-3', ['workMode' => ListingWorkMode::Onsite]);
        $this->listing('offer-1', ['title' => 'Senior PHP Engineer', 'normalizedTitle' => 'senior php engineer']);
        $incremental = $this->rows();

        $this->assertCount(2, $incremental);

        ClusterFeedItemRecord::query()->delete();
        $this->command('feed:rebuild')->expectsOutputToContain('Rebuilt the feed: 2 row(s) written.')->assertSuccessful();

        $this->assertSame($incremental, $this->rows());
    }

    public function test_a_changed_listing_updates_its_row(): void
    {
        $this->activate();
        $this->listing('offer-1');

        $this->listing('offer-1', ['title' => 'Senior PHP Engineer', 'normalizedTitle' => 'senior php engineer']);

        $this->assertSame(1, ClusterFeedItemRecord::query()->count());
        $this->assertSame('Senior PHP Engineer', ClusterFeedItemRecord::query()->firstOrFail()->title);
    }

    public function test_a_listing_that_stops_matching_loses_its_row(): void
    {
        $this->activate();
        $this->listing('offer-1');
        $this->assertSame(1, ClusterFeedItemRecord::query()->count());

        $this->listing('offer-1', ['workMode' => ListingWorkMode::Onsite]);

        $this->assertSame(0, ClusterFeedItemRecord::query()->count());
    }

    public function test_a_new_preset_version_replaces_the_rows_of_the_old_one(): void
    {
        $first = $this->activate();
        $this->listing('offer-1');
        $this->assertSame($first->id, ClusterFeedItemRecord::query()->firstOrFail()->preset_version_id);

        $second = app(CreatePresetVersion::class)($first->presetId, $this->owner->id, $this->document(['workModes' => ['remote']]));
        app(ActivatePresetVersion::class)($first->presetId, $second->id);

        $this->assertSame(0, ClusterFeedItemRecord::query()->count(), 'the hybrid listing no longer matches the new version');

        app(ActivatePresetVersion::class)($first->presetId, $first->id);

        $this->assertSame($first->id, ClusterFeedItemRecord::query()->firstOrFail()->preset_version_id);
    }

    public function test_a_cluster_whose_listings_are_all_removed_stays_but_is_closed(): void
    {
        $this->activate();
        $this->listing('offer-1');
        SourceListing::query()->update(['lifecycle_status' => LifecycleStatus::Removed->value]);

        app(SyncClusterActivity::class)(JobClusterRecord::query()->firstOrFail()->id);

        $row = ClusterFeedItemRecord::query()->firstOrFail();
        $this->assertSame('closed', $row->cluster_status);
        $this->assertSame(0, $row->source_count);
    }

    public function test_a_cluster_of_two_sources_is_one_row_with_both_sources_counted(): void
    {
        Queue::fake();
        $this->activate();
        $other = Source::factory()->create();
        $this->listing('a');
        $this->listing('b', ['sourceId' => $other->id]);
        $a = SourceListing::query()->where('external_id', 'a')->firstOrFail();
        $b = SourceListing::query()->where('external_id', 'b')->firstOrFail();
        $assignment = app(AssignListingToCluster::class)($a->id);
        $this->assertNotNull($assignment);
        JobClusterMemberRecord::factory()->create(['cluster_id' => $assignment->clusterId, 'source_listing_id' => $b->id, 'decision_type' => DecisionType::Manual]);

        $at = new DateTimeImmutable('2026-12-15 12:00:00+00:00');
        app(EvaluateSnapshots::class)([(string) $a->current_snapshot_id, (string) $b->current_snapshot_id], null, $at);

        $rows = ClusterFeedItemRecord::query()->get();
        $this->assertCount(1, $rows);
        $this->assertSame($assignment->clusterId, $rows[0]->cluster_id);
        $this->assertSame(2, $rows[0]->source_count);
        $expectedCodes = [$this->source->code, $other->code];
        sort($expectedCodes);
        $this->assertSame($expectedCodes, $rows[0]->source_codes);
    }

    public function test_an_unknown_cluster_projects_nothing(): void
    {
        $this->assertSame(0, app(ProjectFeed::class)->forCluster('00000000-0000-7000-8000-000000000000'));
    }

    public function test_the_projection_time_comes_from_the_clock(): void
    {
        $this->activate();
        $this->clock->travelTo('2026-12-14 09:30:00');

        $this->listing('offer-1');

        $this->assertSame('2026-12-14 09:30:00', ClusterFeedItemRecord::query()->firstOrFail()->projected_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame($this->clock, app(Clock::class));
    }
}

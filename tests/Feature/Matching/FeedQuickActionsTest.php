<?php

namespace Tests\Feature\Matching;

use App\Models\User;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Matching\Infrastructure\Models\ClusterFeedItemRecord;
use App\Modules\Sources\Infrastructure\Models\SourcePolicyRecord;
use App\Modules\Workflow\Infrastructure\Models\UserJobStateRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia;
use Tests\Support\RecordsListings;
use Tests\TestCase;

/**
 * What a feed card offers without opening the vacancy, and what it marks as new
 * or changed since the previous visit.
 */
class FeedQuickActionsTest extends TestCase
{
    use RecordsListings, RefreshDatabase;

    private const ADMIN_EMAIL = 'admin@sift.test';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->setUpListings();
        config(['sift.admin.email' => self::ADMIN_EMAIL]);
        $this->admin = User::factory()->admin()->create(['email' => self::ADMIN_EMAIL]);
        $this->actingAs($this->admin);

        $version = app(CreatePreset::class)($this->admin->tenant_id, $this->admin->id, [
            'name' => 'PHP backend',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php']],
            'workModes' => ['remote', 'hybrid'],
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ], priority: 100);
        app(ActivatePresetVersion::class)($version->presetId, $version->id);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function listing(string $externalId, array $overrides = []): void
    {
        $this->record($this->newRun(), ['externalId' => $externalId, 'canonicalUrl' => 'https://jobs.example.test/'.$externalId, ...$overrides]);
    }

    private function clusterId(): string
    {
        return JobClusterRecord::query()->firstOrFail()->id;
    }

    private function listingId(): string
    {
        return SourceListing::query()->firstOrFail()->id;
    }

    public function test_a_new_vacancy_offers_every_quick_move_and_its_board(): void
    {
        $this->listing('offer-1');

        $this->get(route('feed.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('items.0.moves', ['saved', 'shortlisted', 'applied', 'dismissed'])
                ->where('items.0.board', ['url' => 'https://jobs.example.test/offer-1', 'name' => $this->source->name])
                ->where('items.0.boards', [['listingId' => $this->listingId(), 'sourceName' => $this->source->name, 'isLive' => true]])
                ->where('items.0.representativeListingId', $this->listingId())
                ->where('items.0.urls.status', route('workflow.status', $this->clusterId(), absolute: false))
                ->where('today', '2026-12-11')
            );
    }

    public function test_a_source_that_must_not_be_named_is_not_named_on_the_card(): void
    {
        SourcePolicyRecord::factory()->create([
            'source_id' => $this->source->id,
            'attribution' => ['link_back_required' => true, 'show_source_name' => false],
        ]);
        $this->listing('offer-1');

        $this->get(route('feed.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('items.0.board.name', 'Original listing')
                ->where('items.0.boards.0.sourceName', 'Original listing')
            );
    }

    public function test_the_offered_moves_follow_the_current_status(): void
    {
        $this->listing('offer-1');
        $status = route('workflow.status', $this->clusterId());

        $this->post($status, ['status' => 'saved']);
        $this->get(route('feed.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('items.0.moves', ['shortlisted', 'applied', 'dismissed']));

        $this->post($status, ['status' => 'applied']);
        $this->get(route('feed.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('items.0.moves', []));
    }

    public function test_a_status_posted_from_the_feed_returns_to_the_same_filtered_feed(): void
    {
        $this->listing('offer-1');
        $feed = route('feed.index', ['q' => 'php']);

        $this->from($feed)
            ->post(route('workflow.status', $this->clusterId()), ['status' => 'shortlisted'])
            ->assertRedirect($feed)
            ->assertSessionHas('success');

        $this->assertSame('shortlisted', ClusterFeedItemRecord::query()->firstOrFail()->workflow_status);
    }

    public function test_a_triage_move_offers_a_way_back_that_undoes_it_once(): void
    {
        $this->listing('offer-1');
        $feed = route('feed.index');
        $undo = ['url' => route('workflow.undo', absolute: false), 'clusters' => [$this->clusterId()]];

        $this->from($feed)->post(route('workflow.status', $this->clusterId()), ['status' => 'saved'])->assertRedirect($feed);
        $this->from($feed)->post(route('workflow.status', $this->clusterId()), ['status' => 'dismissed'])->assertRedirect($feed);

        $this->get($feed)->assertInertia(fn (AssertableInertia $page) => $page->where('flash.undo', $undo));
        $this->get($feed)->assertInertia(fn (AssertableInertia $page) => $page->where('flash.undo', null));

        $this->from($feed)->post(route('workflow.undo'), ['clusters' => [$this->clusterId()]])->assertSessionHas('success');
        $this->assertSame('saved', ClusterFeedItemRecord::query()->firstOrFail()->workflow_status);

        $this->from($feed)->post(route('workflow.undo'), ['clusters' => [$this->clusterId()]])->assertSessionHas('error', 'There is nothing left to undo.');
        $this->assertDatabaseHas('cluster_feed_items', ['workflow_status' => 'saved']);
    }

    public function test_undoing_a_bulk_dismissal_brings_every_vacancy_back(): void
    {
        $this->listing('offer-1');
        $this->listing('offer-2');
        $clusters = ClusterFeedItemRecord::query()->orderBy('cluster_id')->pluck('cluster_id')->all();

        $this->post(route('workflow.bulk'), ['action' => 'dismiss', 'clusters' => $clusters])->assertSessionHas('undo', $clusters);
        $this->post(route('workflow.undo'), ['clusters' => $clusters])->assertSessionHas('success', '2 vacancies are back where they were.');

        $this->assertSame(['new', 'new'], ClusterFeedItemRecord::query()->pluck('workflow_status')->all());
    }

    public function test_an_application_offers_no_way_back_and_cannot_be_undone(): void
    {
        $this->listing('offer-1');

        $this->post(route('workflow.status', $this->clusterId()), ['status' => 'applied'])->assertSessionMissing('undo');
        $this->post(route('workflow.undo'), ['clusters' => [$this->clusterId()]])->assertSessionHas('error');

        $this->assertSame('applied', ClusterFeedItemRecord::query()->firstOrFail()->workflow_status);
    }

    public function test_applying_from_the_feed_records_the_date_and_the_board(): void
    {
        $this->listing('offer-1');

        $this->from(route('feed.index'))
            ->post(route('workflow.status', $this->clusterId()), [
                'status' => 'applied',
                'applied_on' => '2026-12-10',
                'applied_listing_id' => $this->listingId(),
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('feed.index'));

        $state = UserJobStateRecord::query()->firstOrFail();
        $this->assertSame($this->listingId(), $state->applied_listing_id);
        $this->assertStringStartsWith('2026-12-10', (string) $state->applied_at);
    }

    public function test_a_listing_that_left_its_board_offers_no_link_to_it(): void
    {
        $this->listing('offer-1');
        SourceListing::query()->update(['lifecycle_status' => LifecycleStatus::Removed->value]);

        $this->get(route('feed.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('items.0.board', null)
                ->where('items.0.boards.0.isLive', false)
            );
    }

    public function test_nothing_is_marked_on_the_first_visit(): void
    {
        $this->listing('offer-1');

        $this->get(route('feed.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('items.0.isNew', false)
                ->where('items.0.isChanged', false)
            );

        $this->assertNotNull($this->admin->refresh()->feed_last_visited_at);
        $this->assertNull($this->admin->feed_previous_visited_at);
    }

    public function test_a_vacancy_first_seen_since_the_previous_visit_is_marked_new_for_the_whole_visit(): void
    {
        $this->listing('offer-1');
        $this->get(route('feed.index'));

        $this->clock->travelTo('2026-12-11 14:00:00');
        $this->listing('offer-2', ['title' => 'PHP Platform Engineer', 'employerName' => 'Other Company']);

        foreach (['2026-12-11 14:05:00', '2026-12-11 14:30:00'] as $moment) {
            $this->clock->travelTo($moment);

            $this->get(route('feed.index', ['q' => 'Platform']))
                ->assertInertia(fn (AssertableInertia $page) => $page->where('items.0.isNew', true));
            $this->get(route('feed.index', ['q' => 'Senior PHP Developer']))
                ->assertInertia(fn (AssertableInertia $page) => $page->where('items.0.isNew', false));
        }

        $this->clock->travelTo('2026-12-11 16:00:00');

        $this->get(route('feed.index', ['q' => 'Platform']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('items.0.isNew', false));
    }

    public function test_a_material_change_since_the_previous_visit_is_marked_changed(): void
    {
        $this->listing('offer-1');
        $this->get(route('feed.index'));

        $this->clock->travelTo('2026-12-12 12:00:00');
        $this->listing('offer-1', ['workMode' => ListingWorkMode::Remote]);

        $this->get(route('feed.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('items.0.isChanged', true)
                ->where('items.0.isNew', false)
            );
    }

    public function test_the_visit_is_not_moved_on_for_someone_else(): void
    {
        $other = User::factory()->create();

        $this->get(route('feed.index'));

        $this->assertNull($other->refresh()->feed_last_visited_at);
    }
}

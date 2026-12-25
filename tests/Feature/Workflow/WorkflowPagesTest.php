<?php

namespace Tests\Feature\Workflow;

use App\Models\User;
use App\Modules\Deduplication\Application\SyncClusterActivity;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Matching\Application\Data\PresetVersion;
use App\Modules\Matching\Application\ProjectFeed;
use App\Modules\Matching\Infrastructure\Models\ClusterFeedItemRecord;
use App\Modules\Workflow\Application\AddJobNote;
use App\Modules\Workflow\Infrastructure\Models\UserJobNoteRecord;
use App\Modules\Workflow\Infrastructure\Models\UserJobStateEventRecord;
use App\Modules\Workflow\Infrastructure\Models\UserJobStateRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia;
use Tests\Support\RecordsListings;
use Tests\TestCase;

/**
 * The workflow on the real path: the feed and the vacancy page read what the
 * workflow wrote, a change is a POST that redirects back with a flash message,
 * and a refused change says why and leaves the vacancy as it was.
 */
class WorkflowPagesTest extends TestCase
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
    }

    private function activate(): PresetVersion
    {
        $version = app(CreatePreset::class)($this->admin->tenant_id, $this->admin->id, [
            'name' => 'PHP backend',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php'], 'preferred' => ['laravel']],
            'workModes' => ['remote', 'hybrid'],
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ]);

        return app(ActivatePresetVersion::class)($version->presetId, $version->id);
    }

    private function listing(string $externalId): string
    {
        $this->record($this->newRun(), ['externalId' => $externalId, 'title' => 'Senior PHP Developer '.$externalId, 'canonicalUrl' => 'https://jobs.example.test/'.$externalId]);

        return SourceListing::query()->where('external_id', $externalId)->firstOrFail()->id;
    }

    private function clusterOf(string $listingId): string
    {
        return JobClusterRecord::query()->where('representative_listing_id', $listingId)->firstOrFail()->id;
    }

    /**
     * @return array{0: string, 1: string} the listing id and the cluster id
     */
    private function vacancy(string $externalId = 'offer-1'): array
    {
        $listingId = $this->listing($externalId);

        return [$listingId, $this->clusterOf($listingId)];
    }

    private function statusOfFeedRow(string $clusterId): string
    {
        return ClusterFeedItemRecord::query()->where('cluster_id', $clusterId)->firstOrFail()->workflow_status;
    }

    /**
     * @return list<string>
     */
    private function feedTitles(string $query = ''): array
    {
        $titles = [];

        $this->get('/feed'.$query)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$titles): void {
            $titles = array_column($page->toArray()['props']['items'], 'clusterId');
        });

        return $titles;
    }

    public function test_guests_cannot_change_a_workflow_and_a_member_changes_only_their_own(): void
    {
        $this->activate();
        [, $clusterId] = $this->vacancy();
        $requests = [
            ['post', route('workflow.status', $clusterId), ['status' => 'saved']],
            ['post', route('workflow.restore', $clusterId), []],
            ['put', route('workflow.follow-up', $clusterId), ['follow_up_on' => '2026-12-20']],
            ['post', route('workflow.notes.store', $clusterId), ['body' => 'x']],
            ['post', route('workflow.tags.store', $clusterId), ['name' => 'x']],
            ['post', route('workflow.bulk'), ['action' => 'seen', 'clusters' => [$clusterId]]],
        ];

        $this->app['auth']->forgetGuards();
        foreach ($requests as [$method, $url, $data]) {
            $this->{$method}($url, $data)->assertRedirect(route('login'));
        }

        $member = User::factory()->create(['email' => 'member@sift.test']);
        $this->actingAs($member);
        foreach ($requests as [$method, $url, $data]) {
            $this->{$method}($url, $data);
        }

        $this->assertSame([$member->id], UserJobStateRecord::query()->distinct()->pluck('user_id')->all());
        $this->assertSame([$member->id], UserJobNoteRecord::query()->distinct()->pluck('user_id')->all());
    }

    public function test_the_vacancy_page_offers_the_workflow_of_an_untouched_vacancy(): void
    {
        $this->activate();
        [, $clusterId] = $this->vacancy();

        $this->get(route('clusters.show', $clusterId))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Clusters/Show')
                ->where('workflow.status', 'new')
                ->where('workflow.statusLabel', 'New')
                ->where('workflow.isTouched', false)
                ->where('workflow.moves.0', ['status' => 'seen', 'label' => 'Seen'])
                ->where('workflow.restoreTo', null)
                ->where('workflow.events', [])
                ->where('workflow.notes', [])
                ->where('workflow.tags', [])
                ->where('urls.status', "/clusters/{$clusterId}/workflow/status")
                ->where('urls.notes', "/clusters/{$clusterId}/workflow/notes")
                ->where('urls.tags', "/clusters/{$clusterId}/workflow/tags")
                ->where('urls.followUp', "/clusters/{$clusterId}/workflow/follow-up")
                ->where('urls.restore', "/clusters/{$clusterId}/workflow/restore"));
    }

    public function test_a_vacancy_outside_every_feed_still_has_a_workflow(): void
    {
        [, $clusterId] = $this->vacancy();

        $this->post(route('workflow.status', $clusterId), ['status' => 'saved'])->assertRedirect()->assertSessionHas('success');

        $this->get(route('clusters.show', $clusterId))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('feed', null)
            ->where('workflow.status', 'saved'));
    }

    public function test_changing_the_status_redirects_back_shows_in_the_timeline_and_reaches_the_feed(): void
    {
        $this->activate();
        [, $clusterId] = $this->vacancy();

        $this->from(route('clusters.show', $clusterId))
            ->post(route('workflow.status', $clusterId), ['status' => 'saved', 'reason' => 'Good team'])
            ->assertRedirect(route('clusters.show', $clusterId))
            ->assertSessionHas('success');

        $this->assertSame('saved', $this->statusOfFeedRow($clusterId));
        $this->get(route('clusters.show', $clusterId))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('workflow.status', 'saved')
            ->where('workflow.isTouched', true)
            ->where('workflow.events.0.from', 'new')
            ->where('workflow.events.0.to', 'saved')
            ->where('workflow.events.0.origin', 'manual')
            ->where('workflow.events.0.reason', 'Good team')
            ->where('feed.workflowStatus', 'saved'));
    }

    public function test_a_refused_change_flashes_the_reason_and_changes_nothing(): void
    {
        $this->activate();
        [, $clusterId] = $this->vacancy();
        $this->post(route('workflow.status', $clusterId), ['status' => 'applied']);

        $this->from(route('clusters.show', $clusterId))
            ->post(route('workflow.status', $clusterId), ['status' => 'dismissed'])
            ->assertRedirect(route('clusters.show', $clusterId))
            ->assertSessionHas('error', 'A vacancy that is applied cannot become dismissed.');

        $this->assertSame('applied', $this->statusOfFeedRow($clusterId));
        $this->assertSame(1, UserJobStateEventRecord::query()->count());
    }

    public function test_the_status_request_is_validated(): void
    {
        [, $clusterId] = $this->vacancy();

        $this->post(route('workflow.status', $clusterId), [])->assertSessionHasErrors('status');
        $this->post(route('workflow.status', $clusterId), ['status' => 'saved', 'applied_on' => 'yesterday'])->assertSessionHasErrors('applied_on');
        $this->post(route('workflow.status', $clusterId), ['status' => 'applied', 'applied_listing_id' => 'not-a-uuid'])->assertSessionHasErrors('applied_listing_id');
        $this->post(route('workflow.status', $clusterId), ['status' => 'saved', 'reason' => str_repeat('a', 501)])->assertSessionHasErrors('reason');

        $this->assertSame(0, UserJobStateRecord::query()->count());
    }

    public function test_an_unknown_vacancy_is_a_404_everywhere(): void
    {
        $unknown = '3f2b1c0e-7a1d-4a8e-9d55-0c1d2e3f4a5b';

        $this->post(route('workflow.status', $unknown), ['status' => 'saved'])->assertNotFound();
        $this->post(route('workflow.restore', $unknown))->assertNotFound();
        $this->put(route('workflow.follow-up', $unknown), ['follow_up_on' => '2026-12-20'])->assertNotFound();
        $this->post(route('workflow.notes.store', $unknown), ['body' => 'x'])->assertNotFound();
        $this->post(route('workflow.tags.store', $unknown), ['name' => 'x'])->assertNotFound();
        $this->post(route('workflow.status', 'not-a-uuid'), ['status' => 'saved'])->assertNotFound();
    }

    public function test_applying_through_a_source_records_where_and_when(): void
    {
        $this->activate();
        [$listingId, $clusterId] = $this->vacancy();

        $this->post(route('workflow.status', $clusterId), ['status' => 'applied', 'applied_on' => '2026-12-09', 'applied_listing_id' => $listingId])->assertSessionHas('success');

        $this->get(route('clusters.show', $clusterId))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('workflow.status', 'applied')
            ->where('workflow.appliedListingId', $listingId)
            ->where('workflow.appliedAt', fn (string $at): bool => str_starts_with($at, '2026-12-09')));
    }

    public function test_dismissing_hides_the_vacancy_from_the_feed_and_restoring_brings_it_back(): void
    {
        $this->activate();
        [, $first] = $this->vacancy('offer-1');
        [, $second] = $this->vacancy('offer-2');
        $this->assertEqualsCanonicalizing([$first, $second], $this->feedTitles());

        $this->post(route('workflow.status', $first), ['status' => 'saved']);
        $this->post(route('workflow.status', $first), ['status' => 'dismissed']);

        $this->assertSame([$second], $this->feedTitles());
        $this->get('/feed?status[]=dismissed')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('items', 1)
            ->where('items.0.clusterId', $first)
            ->where('items.0.workflowStatus', 'dismissed')
            ->where('filters.status', ['dismissed']));

        $this->get(route('clusters.show', $first))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('workflow.status', 'dismissed')
            ->where('workflow.moves', [])
            ->where('workflow.restoreTo', ['status' => 'saved', 'label' => 'Saved']));

        $this->post(route('workflow.restore', $first))->assertSessionHas('success');

        $this->assertEqualsCanonicalizing([$first, $second], $this->feedTitles());
        $this->assertSame('saved', $this->statusOfFeedRow($first));
    }

    public function test_archived_vacancies_are_hidden_too_and_the_status_filter_offers_them(): void
    {
        $this->activate();
        [, $first] = $this->vacancy('offer-1');
        $this->vacancy('offer-2');
        $this->post(route('workflow.status', $first), ['status' => 'archived']);

        $this->get('/feed')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('items', 1)
            ->where('filters.status', [])
            ->where('options.statuses.0.value', 'archived')
            ->where('options.statuses.1.value', 'new'));

        $this->get('/feed?status[]=archived&status[]=new')->assertInertia(fn (AssertableInertia $page) => $page->has('items', 2));
    }

    public function test_the_other_statuses_stay_in_the_default_feed(): void
    {
        $this->activate();
        $paths = [
            'seen' => ['seen'],
            'saved' => ['saved'],
            'shortlisted' => ['shortlisted'],
            'applied' => ['applied'],
            'interviewing' => ['applied', 'interviewing'],
            'offer' => ['applied', 'offer'],
            'rejected' => ['applied', 'rejected'],
            'withdrawn' => ['applied', 'withdrawn'],
        ];
        $i = 0;

        foreach ($paths as $steps) {
            [, $clusterId] = $this->vacancy('offer-'.$i++);

            foreach ($steps as $step) {
                $this->post(route('workflow.status', $clusterId), ['status' => $step]);
            }
        }

        $this->assertCount(8, $this->feedTitles());
        $this->get('/feed?status[]=interviewing')->assertInertia(fn (AssertableInertia $page) => $page->has('items', 1)->where('items.0.workflowStatus', 'interviewing'));
    }

    public function test_a_status_set_before_the_vacancy_matches_any_preset_is_there_when_it_does(): void
    {
        [, $clusterId] = $this->vacancy();
        $this->post(route('workflow.status', $clusterId), ['status' => 'shortlisted']);
        $this->assertSame(0, ClusterFeedItemRecord::query()->count());

        $this->activate();

        $this->assertSame('shortlisted', $this->statusOfFeedRow($clusterId));
    }

    public function test_a_rebuild_and_a_re_projection_keep_the_status(): void
    {
        $this->activate();
        [, $clusterId] = $this->vacancy();
        $this->post(route('workflow.status', $clusterId), ['status' => 'saved']);

        $this->assertSame(0, Artisan::call('feed:rebuild'));
        $this->assertSame('saved', $this->statusOfFeedRow($clusterId));

        ClusterFeedItemRecord::query()->delete();
        app(ProjectFeed::class)->forCluster($clusterId);
        $this->assertSame('saved', ClusterFeedItemRecord::query()->where('cluster_id', $clusterId)->firstOrFail()->workflow_status);
    }

    public function test_state_notes_and_tags_survive_the_source_listing_being_removed(): void
    {
        $this->activate();
        [$listingId, $clusterId] = $this->vacancy();
        $this->post(route('workflow.status', $clusterId), ['status' => 'applied', 'applied_listing_id' => $listingId]);
        $this->post(route('workflow.notes.store', $clusterId), ['body' => 'Recruiter is Anna']);
        $this->post(route('workflow.tags.store', $clusterId), ['name' => 'dream job']);
        $this->put(route('workflow.follow-up', $clusterId), ['follow_up_on' => '2026-12-20', 'next_action' => 'Ask for feedback']);

        SourceListing::query()->update(['lifecycle_status' => LifecycleStatus::Removed->value]);
        app(SyncClusterActivity::class)($clusterId);

        $this->assertSame('applied', $this->statusOfFeedRow($clusterId));
        $this->get(route('clusters.show', $clusterId))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('cluster.isClosed', true)
            ->where('workflow.status', 'applied')
            ->where('workflow.appliedListingId', $listingId)
            ->where('workflow.notes.0.body', 'Recruiter is Anna')
            ->where('workflow.tags.0.name', 'dream job')
            ->where('workflow.followUpOn', '2026-12-20')
            ->where('workflow.nextAction', 'Ask for feedback'));
    }

    public function test_a_source_lifecycle_change_never_overwrites_the_workflow(): void
    {
        $this->activate();
        [, $clusterId] = $this->vacancy();
        $this->post(route('workflow.status', $clusterId), ['status' => 'dismissed']);

        SourceListing::query()->update(['lifecycle_status' => LifecycleStatus::Removed->value]);
        app(SyncClusterActivity::class)($clusterId);
        SourceListing::query()->update(['lifecycle_status' => LifecycleStatus::Active->value]);
        app(SyncClusterActivity::class)($clusterId);

        $this->assertSame('dismissed', UserJobStateRecord::query()->firstOrFail()->status);
        $this->assertSame('dismissed', $this->statusOfFeedRow($clusterId));
        $this->assertSame(1, UserJobStateEventRecord::query()->count());
    }

    public function test_follow_up_notes_and_tags_are_managed_over_http(): void
    {
        [, $clusterId] = $this->vacancy();

        $this->put(route('workflow.follow-up', $clusterId), ['follow_up_on' => '2026-12-20', 'next_action' => 'Call'])->assertSessionHas('success');
        $this->post(route('workflow.notes.store', $clusterId), ['body' => "Line one\nLine two"])->assertSessionHas('success');
        $this->post(route('workflow.tags.store', $clusterId), ['name' => 'Remote'])->assertSessionHas('success');

        $page = $this->get(route('clusters.show', $clusterId));
        $page->assertInertia(fn (AssertableInertia $inertia) => $inertia
            ->where('workflow.followUpOn', '2026-12-20')
            ->where('workflow.nextAction', 'Call')
            ->where('workflow.notes.0.body', "Line one\nLine two")
            ->where('workflow.tags.0.name', 'Remote')
            ->where('workflow.knownTags', ['Remote']));

        $props = $page->viewData('page')['props']['workflow'] ?? $page->original->getData()['page']['props']['workflow'];
        $noteId = $props['notes'][0]['id'];
        $tagId = $props['tags'][0]['id'];

        $this->delete(route('workflow.notes.destroy', [$clusterId, $noteId]))->assertSessionHas('success');
        $this->delete(route('workflow.tags.destroy', [$clusterId, $tagId]))->assertSessionHas('success');
        $this->put(route('workflow.follow-up', $clusterId), [])->assertSessionHas('success');

        $this->get(route('clusters.show', $clusterId))->assertInertia(fn (AssertableInertia $inertia) => $inertia
            ->where('workflow.notes', [])
            ->where('workflow.tags', [])
            ->where('workflow.followUpOn', null)
            ->where('workflow.knownTags', ['Remote']));
    }

    public function test_bad_notes_tags_and_follow_ups_are_refused_without_a_trace(): void
    {
        [, $clusterId] = $this->vacancy();

        $this->post(route('workflow.notes.store', $clusterId), ['body' => ''])->assertSessionHasErrors('body');
        $this->post(route('workflow.notes.store', $clusterId), ['body' => str_repeat('a', 5001)])->assertSessionHasErrors('body');
        $this->post(route('workflow.notes.store', $clusterId), ['body' => "  \n  "])->assertSessionHasErrors('body');
        $this->post(route('workflow.tags.store', $clusterId), ['name' => ''])->assertSessionHasErrors('name');
        $this->post(route('workflow.tags.store', $clusterId), ['name' => str_repeat('a', 41)])->assertSessionHas('error');
        $this->put(route('workflow.follow-up', $clusterId), ['follow_up_on' => '20/12/2026'])->assertSessionHasErrors('follow_up_on');
        $this->put(route('workflow.follow-up', $clusterId), ['next_action' => str_repeat('a', 201)])->assertSessionHasErrors('next_action');

        $this->assertSame(0, UserJobNoteRecord::query()->count());
        $this->assertSame(0, UserJobStateRecord::query()->count());
    }

    public function test_the_eleventh_tag_is_refused_with_a_message(): void
    {
        [, $clusterId] = $this->vacancy();

        foreach (range(1, 10) as $i) {
            $this->post(route('workflow.tags.store', $clusterId), ['name' => "tag {$i}"])->assertSessionHas('success');
        }

        $this->post(route('workflow.tags.store', $clusterId), ['name' => 'tag 11'])->assertSessionHas('error', 'A vacancy can have at most 10 tags.');
    }

    public function test_another_users_note_cannot_be_deleted_through_the_page(): void
    {
        [, $clusterId] = $this->vacancy();
        $stranger = User::factory()->create();
        $note = app(AddJobNote::class)($stranger->id, $clusterId, 'private');

        $this->delete(route('workflow.notes.destroy', [$clusterId, $note->id]))->assertNotFound();

        $this->assertSame(1, UserJobNoteRecord::query()->count());
        $this->get(route('clusters.show', $clusterId))->assertInertia(fn (AssertableInertia $page) => $page->where('workflow.notes', []));
    }

    public function test_the_vacancy_page_escapes_a_note_with_markup(): void
    {
        [, $clusterId] = $this->vacancy();
        $this->post(route('workflow.notes.store', $clusterId), ['body' => '<script>alert("xss")</script>']);
        $this->post(route('workflow.tags.store', $clusterId), ['name' => '<img src=x onerror=alert(1)>']);

        $this->get(route('clusters.show', $clusterId))
            ->assertOk()
            ->assertDontSee('<script>alert', false)
            ->assertDontSee('<img src=x', false);
    }

    public function test_the_feed_bulk_dismiss_and_seen_report_what_they_did(): void
    {
        $this->activate();
        [, $a] = $this->vacancy('offer-1');
        [, $b] = $this->vacancy('offer-2');
        [, $applied] = $this->vacancy('offer-3');
        $this->post(route('workflow.status', $applied), ['status' => 'applied']);

        $this->post(route('workflow.bulk'), ['action' => 'seen', 'clusters' => [$a, $b, $applied]])
            ->assertSessionHas('success', 'Marked as seen: 2 vacancies. 1 could not make that move and were left as they are.');
        $this->assertSame('seen', $this->statusOfFeedRow($a));
        $this->assertSame('applied', $this->statusOfFeedRow($applied));

        $this->post(route('workflow.bulk'), ['action' => 'dismiss', 'clusters' => [$a, $b]])->assertSessionHas('success', 'Dismissed 2 vacancies.');
        $this->assertSame([$applied], $this->feedTitles());
        $this->assertSame(['manual', 'bulk', 'bulk', 'bulk', 'bulk'], UserJobStateEventRecord::query()->orderBy('sequence')->pluck('origin')->all());
    }

    public function test_a_bulk_request_with_an_unknown_vacancy_changes_nothing(): void
    {
        $this->activate();
        [, $a] = $this->vacancy();

        $this->post(route('workflow.bulk'), ['action' => 'dismiss', 'clusters' => [$a, '3f2b1c0e-7a1d-4a8e-9d55-0c1d2e3f4a5b']])
            ->assertSessionHas('error');

        $this->assertSame('new', $this->statusOfFeedRow($a));
        $this->assertSame(0, UserJobStateRecord::query()->count());
    }

    public function test_the_bulk_request_is_validated(): void
    {
        [, $a] = $this->vacancy();

        $this->post(route('workflow.bulk'), ['action' => 'seen', 'clusters' => []])->assertSessionHasErrors('clusters');
        $this->post(route('workflow.bulk'), ['action' => 'seen'])->assertSessionHasErrors('clusters');
        $this->post(route('workflow.bulk'), ['action' => 'seen', 'clusters' => ['nope']])->assertSessionHasErrors('clusters.0');
        $this->post(route('workflow.bulk'), ['action' => 'archive', 'clusters' => [$a]])->assertSessionHasErrors('action');
        $this->post(route('workflow.bulk'), ['action' => 'seen', 'clusters' => array_fill(0, 201, $a)])->assertSessionHasErrors('clusters');

        $this->assertSame(0, UserJobStateRecord::query()->count());
    }

    public function test_the_feed_knows_where_to_send_a_bulk_action(): void
    {
        $this->get('/feed')->assertInertia(fn (AssertableInertia $page) => $page->where('urls.bulk', '/workflow/bulk'));
    }

    public function test_projecting_a_dismissed_vacancy_again_does_not_bring_it_back(): void
    {
        $this->activate();
        [, $clusterId] = $this->vacancy();
        $this->post(route('workflow.status', $clusterId), ['status' => 'dismissed']);

        app(ProjectFeed::class)->forCluster($clusterId);

        $this->assertSame([], $this->feedTitles());
        $this->assertSame('dismissed', $this->statusOfFeedRow($clusterId));
    }
}

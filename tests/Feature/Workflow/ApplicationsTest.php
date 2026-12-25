<?php

namespace Tests\Feature\Workflow;

use App\Models\User;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Workflow\Infrastructure\Models\ExternalApplicationRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Support\RecordsListings;
use Tests\TestCase;

/**
 * The applications page: vacancies of Sift the user applied to together with
 * the applications entered by hand.
 */
class ApplicationsTest extends TestCase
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

    /**
     * Records a vacancy and marks it applied through its board.
     *
     * @return string the cluster id
     */
    private function appliedVacancy(string $appliedOn = '2026-12-05'): string
    {
        $this->record($this->newRun(), ['externalId' => 'offer-1', 'canonicalUrl' => 'https://jobs.example.test/offer-1']);
        $clusterId = JobClusterRecord::query()->firstOrFail()->id;

        $this->post(route('workflow.status', $clusterId), [
            'status' => 'applied',
            'applied_on' => $appliedOn,
            'applied_listing_id' => SourceListing::query()->firstOrFail()->id,
        ])->assertSessionHasNoErrors();

        return $clusterId;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function entry(array $overrides = []): array
    {
        return array_merge([
            'company' => 'Initech',
            'title' => 'Go Developer',
            'url' => 'https://initech.example.test/jobs/7',
            'applied_on' => '2026-12-09',
            'status' => 'applied',
            'channel' => 'LinkedIn',
            'follow_up_on' => '2026-12-20',
            'next_action' => 'Ask about the process',
            'notes' => 'Recruiter wrote first.',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    private function rows(array $query = []): array
    {
        return $this->get(route('applications.index', $query))->assertOk()->viewData('page')['props']['rows'];
    }

    public function test_the_page_lists_both_kinds_latest_first_and_only_the_users_own(): void
    {
        $clusterId = $this->appliedVacancy();
        $this->post(route('applications.store'), $this->entry())->assertSessionHasNoErrors();
        ExternalApplicationRecord::factory()->create(['company' => 'Somebody Else']);

        $rows = $this->rows();

        $this->assertSame(['manual', 'sift'], array_column($rows, 'kind'));
        $this->assertSame('Initech', $rows[0]['company']);
        $this->assertSame('https://initech.example.test/jobs/7', $rows[0]['externalUrl']);
        $this->assertSame('LinkedIn', $rows[0]['channel']);
        $this->assertSame('Senior PHP Developer', $rows[1]['title']);
        $this->assertSame('Acme Sp. z o.o.', $rows[1]['company']);
        $this->assertSame('2026-12-05', $rows[1]['appliedOn']);
        $this->assertSame($this->source->name, $rows[1]['channel']);
        $this->assertSame(['interviewing', 'offer', 'rejected', 'withdrawn'], $rows[1]['moves']);
        $this->assertSame(route('clusters.show', $clusterId, absolute: false), $rows[1]['urls']['show']);
        $this->assertSame(route('workflow.status', $clusterId, absolute: false), $rows[1]['urls']['stage']);
    }

    public function test_the_latest_note_of_a_sift_vacancy_is_shown(): void
    {
        $clusterId = $this->appliedVacancy();
        $this->post(route('workflow.notes.store', $clusterId), ['body' => 'First']);
        $this->clock->travelTo('2026-12-11 13:00:00');
        $this->post(route('workflow.notes.store', $clusterId), ['body' => 'Phone screen booked']);

        $this->assertSame('Phone screen booked', $this->rows()[0]['note']);
    }

    public function test_the_list_filters_by_stage_and_kind_and_sorts_with_missing_dates_last(): void
    {
        $this->admin->update(['follow_up_days' => null]);
        $this->appliedVacancy();
        $this->post(route('applications.store'), $this->entry(['status' => 'interviewing']));

        $this->assertSame(['sift'], array_column($this->rows(['kind' => 'sift']), 'kind'));
        $this->assertSame(['manual'], array_column($this->rows(['stage' => 'interviewing']), 'kind'));
        $this->assertSame([], $this->rows(['stage' => 'offer']));
        $this->assertSame(['sift', 'manual'], array_column($this->rows(['sort' => 'applied', 'dir' => 'asc']), 'kind'));
        $this->assertSame(['manual', 'sift'], array_column($this->rows(['sort' => 'stage', 'dir' => 'desc']), 'kind'));

        foreach (['asc', 'desc'] as $direction) {
            $this->assertSame(['manual', 'sift'], array_column($this->rows(['sort' => 'follow_up', 'dir' => $direction]), 'kind'));
        }
    }

    public function test_a_hand_entered_application_can_be_changed_moved_and_deleted(): void
    {
        $this->post(route('applications.store'), $this->entry())->assertSessionHas('success');
        $id = ExternalApplicationRecord::query()->firstOrFail()->id;

        $this->put(route('applications.update', $id), $this->entry(['title' => 'Staff Go Developer', 'url' => '', 'channel' => '']))->assertSessionHas('success');
        $this->post(route('applications.stage', $id), ['status' => 'offer'])->assertSessionHas('success');

        $record = ExternalApplicationRecord::query()->firstOrFail();
        $this->assertSame(['Staff Go Developer', 'offer', null, null], [$record->title, $record->status, $record->url, $record->channel]);

        $this->delete(route('applications.destroy', $id))->assertSessionHas('success');
        $this->assertDatabaseCount('user_external_applications', 0);
    }

    public function test_a_sift_application_moves_stage_by_the_workflow_rules(): void
    {
        $clusterId = $this->appliedVacancy();

        $this->from(route('applications.index'))
            ->post(route('workflow.status', $clusterId), ['status' => 'interviewing'])
            ->assertRedirect(route('applications.index'));

        $this->assertSame('interviewing', $this->rows()[0]['stage']);
    }

    public function test_someone_elses_entry_is_not_found(): void
    {
        $record = ExternalApplicationRecord::factory()->create();

        $this->put(route('applications.update', $record->id), $this->entry())->assertNotFound();
        $this->post(route('applications.stage', $record->id), ['status' => 'offer'])->assertNotFound();
        $this->delete(route('applications.destroy', $record->id))->assertNotFound();

        $this->assertSame('applied', $record->refresh()->status);
    }

    public function test_guests_cannot_use_the_page_and_a_member_sees_only_their_own(): void
    {
        $this->app['auth']->forgetGuards();
        $this->get(route('applications.index'))->assertRedirect(route('login'));

        $this->actingAs($this->admin);
        $this->post(route('applications.store'), $this->entry());
        $this->actingAs(User::factory()->create(['email' => 'member@sift.test']));

        $this->assertSame([], $this->rows());
    }

    public function test_an_entry_that_is_not_valid_is_refused(): void
    {
        $invalid = [
            ['url', 'javascript:alert(1)'],
            ['url', 'ftp://example.test/job'],
            ['applied_on', '2026-12-13'],
            ['applied_on', 'yesterday'],
            ['company', ''],
            ['title', str_repeat('a', 201)],
            ['channel', str_repeat('a', 61)],
            ['status', 'saved'],
        ];
        // Validation compares with the framework's today.
        $this->travelTo('2026-12-11 12:00:00');

        foreach ($invalid as [$field, $value]) {
            $this->post(route('applications.store'), $this->entry([$field => $value]))->assertSessionHasErrors($field);
        }

        $this->assertDatabaseCount('user_external_applications', 0);
    }

    public function test_a_follow_up_that_has_passed_is_overdue_only_while_the_application_is_open(): void
    {
        $this->travelTo('2026-12-11 12:00:00');
        $this->clock->travelTo('2026-12-11 12:00:00');

        foreach ([
            ['title' => 'Passed and open', 'follow_up_on' => '2026-12-10', 'status' => 'interviewing'],
            ['title' => 'Due today', 'follow_up_on' => '2026-12-11', 'status' => 'applied'],
            ['title' => 'Due later', 'follow_up_on' => '2026-12-20', 'status' => 'applied'],
            ['title' => 'Passed but rejected', 'follow_up_on' => '2026-12-01', 'status' => 'rejected'],
            ['title' => 'No follow-up', 'follow_up_on' => null, 'status' => 'applied'],
        ] as $row) {
            $this->post(route('applications.store'), $this->entry($row))->assertSessionHasNoErrors();
        }

        $overdue = [];

        foreach ($this->rows() as $row) {
            $overdue[$row['title']] = $row['followUpOverdue'];
        }

        $this->assertEqualsCanonicalizing([
            'Passed and open' => true,
            'Due today' => false,
            'Due later' => false,
            'Passed but rejected' => false,
            'No follow-up' => false,
        ], $overdue);
    }

    public function test_entering_a_vacancy_already_in_the_feed_points_to_it(): void
    {
        $version = app(CreatePreset::class)($this->admin->tenant_id, $this->admin->id, [
            'name' => 'PHP backend',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php']],
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ], priority: 100);
        app(ActivatePresetVersion::class)($version->presetId, $version->id);
        $this->record($this->newRun(), ['externalId' => 'offer-1']);
        $clusterId = JobClusterRecord::query()->firstOrFail()->id;
        $query = ['company' => 'acme', 'title' => ' senior php  developer '];

        $this->get(route('applications.index', $query))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('lookalike.title', 'Senior PHP Developer')
                ->where('lookalike.url', route('clusters.show', $clusterId, absolute: false))
            );

        $this->get(route('applications.index', ['company' => 'Initech', 'title' => 'Senior PHP Developer']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('lookalike', null));

        $this->post(route('workflow.status', $clusterId), ['status' => 'applied']);

        $this->get(route('applications.index', $query))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('lookalike', null));

        $this->get(route('feed.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('items.0.applied.on', '2026-12-11')
                ->where('items.0.applied.via', null)
            );
    }

    public function test_the_personal_export_includes_hand_entered_applications(): void
    {
        $this->post(route('applications.store'), $this->entry());
        ExternalApplicationRecord::factory()->create(['company' => 'Somebody Else']);

        $this->assertSame(0, Artisan::call('workflow:export', ['user' => $this->admin->id]));
        $export = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(['Initech'], array_column($export['applications'], 'company'));
        $this->assertSame('2026-12-09', $export['applications'][0]['appliedOn']);
    }

    /**
     * Records a vacancy that no preset selects, so the feed does not hold it.
     *
     * @return string the cluster id
     */
    private function fetchedVacancy(string $externalId = 'offer-1'): string
    {
        $this->record($this->newRun(), ['externalId' => $externalId, 'canonicalUrl' => 'https://jobs.example.test/'.$externalId]);

        return JobClusterRecord::query()->orderByDesc('created_at')->firstOrFail()->id;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function tracked(string $clusterId, array $overrides = []): array
    {
        return array_merge([
            'cluster_id' => $clusterId,
            'applied_on' => '2026-12-09',
            'applied_listing_id' => SourceListing::query()->value('id'),
            'status' => 'applied',
            'follow_up_on' => '2026-12-20',
            'next_action' => 'Send the portfolio',
            'notes' => 'Referred by a friend.',
        ], $overrides);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function candidates(string $find): array
    {
        return $this->get(route('applications.index', ['find' => $find]))->assertOk()->viewData('page')['props']['candidates'];
    }

    public function test_fetched_vacancies_are_found_by_title_or_company_even_outside_the_feed(): void
    {
        $clusterId = $this->fetchedVacancy();
        $this->get(route('feed.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('items', []));

        foreach (['senior php', 'ACME'] as $find) {
            $found = $this->candidates($find);

            $this->assertSame([$clusterId], array_column($found, 'clusterId'));
            $this->assertSame(['Senior PHP Developer', 'Acme Sp. z o.o.', 'new', true, null], [$found[0]['title'], $found[0]['company'], $found[0]['status'], $found[0]['isTrackable'], $found[0]['reason']]);
            $this->assertSame([$this->source->name], array_column($found[0]['boards'], 'sourceName'));
        }

        $this->assertSame([], $this->candidates('golang'));
        $this->assertSame([], $this->candidates('a'));
        $this->assertSame([], $this->candidates('  '));
    }

    public function test_a_vacancy_that_cannot_be_marked_as_applied_to_says_why(): void
    {
        $applied = $this->appliedVacancy();
        $found = $this->candidates('senior php');

        $this->assertSame([$applied], array_column($found, 'clusterId'));
        $this->assertFalse($found[0]['isTrackable']);
        $this->assertSame('Already in your applications.', $found[0]['reason']);

        $this->post(route('workflow.status', $applied), ['status' => 'archived']);
        $this->assertStringContainsString('Restore it', (string) $this->candidates('senior php')[0]['reason']);
    }

    public function test_a_fetched_vacancy_is_added_as_a_sift_application_with_its_follow_up_and_note(): void
    {
        $clusterId = $this->fetchedVacancy();
        $this->travelTo('2026-12-11 12:00:00');

        $this->post(route('applications.track'), $this->tracked($clusterId, ['status' => 'interviewing']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $row = $this->rows()[0];

        $this->assertSame(['sift', $clusterId, 'interviewing', '2026-12-09', $this->source->name], [$row['kind'], $row['id'], $row['stage'], $row['appliedOn'], $row['channel']]);
        $this->assertSame(['2026-12-20', 'Send the portfolio', 'Referred by a friend.'], [$row['followUpOn'], $row['nextAction'], $row['note']]);
        $this->assertEqualsCanonicalizing(
            ['new>applied', 'applied>interviewing'],
            DB::table('user_job_state_events')->get()->map(static fn (object $event): string => $event->old_status.'>'.$event->new_status)->all(),
        );
        $this->assertDatabaseCount('user_external_applications', 0);
    }

    public function test_a_refused_application_to_a_fetched_vacancy_stores_nothing(): void
    {
        $clusterId = $this->fetchedVacancy();
        $this->post(route('workflow.status', $clusterId), ['status' => 'dismissed']);

        $this->post(route('applications.track'), $this->tracked($clusterId))->assertSessionHas('error');

        $this->assertDatabaseCount('user_job_notes', 0);
        $this->assertSame('dismissed', DB::table('user_job_states')->value('status'));
        $this->assertNull(DB::table('user_job_states')->value('follow_up_on'));
        $this->assertSame([], $this->rows());
    }

    public function test_an_application_to_a_fetched_vacancy_that_is_not_valid_is_refused(): void
    {
        $clusterId = $this->fetchedVacancy();
        $this->travelTo('2026-12-11 12:00:00');

        foreach ([['applied_on', '2026-12-13'], ['status', 'saved'], ['cluster_id', 'nope'], ['applied_listing_id', 'nope']] as [$field, $value]) {
            $this->post(route('applications.track'), $this->tracked($clusterId, [$field => $value]))->assertSessionHasErrors($field);
        }

        $this->post(route('applications.track'), $this->tracked($clusterId, ['applied_listing_id' => (string) Str::uuid()]))->assertSessionHas('error');
        $this->assertDatabaseCount('user_job_states', 0);
    }

    public function test_an_unknown_vacancy_is_not_found(): void
    {
        $this->post(route('applications.track'), $this->tracked((string) Str::uuid(), ['applied_listing_id' => null]))->assertNotFound();
    }

    public function test_the_follow_up_and_a_note_of_a_sift_application_can_be_changed_from_the_page(): void
    {
        $clusterId = $this->appliedVacancy();
        $urls = $this->rows()[0]['urls'];

        $this->assertSame(route('workflow.follow-up', $clusterId, absolute: false), $urls['followUp']);
        $this->assertSame(route('workflow.notes.store', $clusterId, absolute: false), $urls['notes']);

        $this->put($urls['followUp'], ['follow_up_on' => '2026-12-18', 'next_action' => 'Call the recruiter'])->assertSessionHasNoErrors();
        $this->post($urls['notes'], ['body' => 'Phone screen booked'])->assertSessionHasNoErrors();

        $row = $this->rows()[0];

        $this->assertSame(['2026-12-18', 'Call the recruiter', 'Phone screen booked'], [$row['followUpOn'], $row['nextAction'], $row['note']]);
    }

    public function test_the_listing_page_offers_to_add_the_vacancy_as_an_application_and_the_table_does_not(): void
    {
        $clusterId = $this->fetchedVacancy();
        $listingId = (string) SourceListing::query()->value('id');

        $table = $this->get(route('listings.index'))->assertOk()->viewData('page')['props'];
        $this->assertArrayNotHasKey('application', $table['listings']['items'][0]);
        $this->assertArrayNotHasKey('tracking', $table);

        $shown = $this->get(route('listings.show', $listingId))->assertOk()->viewData('page')['props'];
        $application = $shown['listing']['application'];

        $this->assertSame([$clusterId, true, null], [$application['clusterId'], $application['isTrackable'], $application['reason']]);
        $this->assertSame([$this->source->name], array_column($application['boards'], 'sourceName'));
        $this->assertSame(route('applications.track', absolute: false), $shown['tracking']['trackUrl']);
        $this->assertSame(7, $shown['tracking']['followUpDays']);
        $this->assertSame(['applied', 'interviewing', 'offer', 'rejected', 'withdrawn'], array_column($shown['tracking']['stages'], 'value'));

        $this->post(route('applications.track'), $this->tracked($clusterId))->assertSessionHasNoErrors();

        $application = $this->get(route('listings.show', $listingId))->viewData('page')['props']['listing']['application'];
        $this->assertFalse($application['isTrackable']);
        $this->assertSame('Already in your applications.', $application['reason']);
        $this->assertSame('applied', $application['status']);
    }

    public function test_a_member_has_no_listings_table_and_sees_none_of_the_admins_applications(): void
    {
        $this->appliedVacancy();
        $member = User::factory()->create(['email' => 'member@sift.test']);
        $this->actingAs($member);

        $this->assertSame([], $this->rows());
        $this->get(route('listings.index'))->assertForbidden();
    }
}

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

    private const OWNER_EMAIL = 'owner@sift.test';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->setUpListings();
        config(['sift.owner.email' => self::OWNER_EMAIL]);
        $this->owner = User::factory()->owner()->create(['email' => self::OWNER_EMAIL]);
        $this->actingAs($this->owner);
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

    public function test_guests_and_other_accounts_cannot_use_the_page(): void
    {
        $this->app['auth']->forgetGuards();
        $this->get(route('applications.index'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create(['email' => 'intruder@sift.test']));
        $this->get(route('applications.index'))->assertForbidden();
        $this->post(route('applications.store'), $this->entry())->assertForbidden();
        $this->assertDatabaseCount('user_external_applications', 0);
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

    public function test_entering_a_vacancy_already_in_the_feed_points_to_it(): void
    {
        $version = app(CreatePreset::class)($this->owner->tenant_id, $this->owner->id, [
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

        $this->assertSame(0, Artisan::call('workflow:export', ['user' => $this->owner->id]));
        $export = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(['Initech'], array_column($export['applications'], 'company'));
        $this->assertSame('2026-12-09', $export['applications'][0]['appliedOn']);
    }
}

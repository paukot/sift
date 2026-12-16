<?php

namespace Tests\Feature\Operations;

use App\Models\User;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Workflow\Infrastructure\Models\ExternalApplicationRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\RecordsListings;
use Tests\TestCase;

/**
 * The "My search" section of the dashboard: follow-ups, applications under way
 * and matches new since the last visit to the feed.
 */
class MySearchDashboardTest extends TestCase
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
     * @return array<string, mixed>
     */
    private function mySearch(): array
    {
        return $this->get(route('dashboard'))->assertOk()->viewData('page')['props']['mySearch'];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function entry(array $attributes): ExternalApplicationRecord
    {
        return ExternalApplicationRecord::factory()->create(['user_id' => $this->admin->id, ...$attributes]);
    }

    public function test_follow_ups_that_are_late_or_due_within_a_week_are_listed_earliest_first(): void
    {
        $this->record($this->newRun(), ['externalId' => 'offer-1']);
        $clusterId = JobClusterRecord::query()->firstOrFail()->id;
        $this->put(route('workflow.follow-up', $clusterId), ['follow_up_on' => '2026-12-14', 'next_action' => 'Write back']);
        $this->entry(['title' => 'Late one', 'follow_up_on' => '2026-12-09']);
        $this->entry(['title' => 'Last day', 'follow_up_on' => '2026-12-18']);
        $this->entry(['title' => 'Too far', 'follow_up_on' => '2026-12-19']);
        ExternalApplicationRecord::factory()->create(['title' => 'Somebody else', 'follow_up_on' => '2026-12-09']);

        $followUps = $this->mySearch()['followUps'];

        $this->assertSame(['Late one', 'Senior PHP Developer', 'Last day'], array_column($followUps, 'title'));
        $this->assertSame([true, false, false], array_column($followUps, 'isOverdue'));
        $this->assertSame(route('clusters.show', $clusterId, absolute: false), $followUps[1]['url']);
        $this->assertSame('Write back', $followUps[1]['nextAction']);
    }

    public function test_a_dismissed_vacancy_asks_for_no_follow_up(): void
    {
        $this->record($this->newRun(), ['externalId' => 'offer-1']);
        $clusterId = JobClusterRecord::query()->firstOrFail()->id;
        $this->put(route('workflow.follow-up', $clusterId), ['follow_up_on' => '2026-12-11']);
        $this->post(route('workflow.status', $clusterId), ['status' => 'dismissed']);

        $this->assertSame([], $this->mySearch()['followUps']);
    }

    public function test_live_stages_are_counted_over_both_kinds_and_link_to_the_filtered_list(): void
    {
        $this->record($this->newRun(), ['externalId' => 'offer-1']);
        $this->post(route('workflow.status', JobClusterRecord::query()->firstOrFail()->id), ['status' => 'applied']);
        $this->entry(['status' => 'applied']);
        $this->entry(['status' => 'interviewing']);
        $this->entry(['status' => 'rejected']);
        ExternalApplicationRecord::factory()->create(['status' => 'offer']);

        $stages = $this->mySearch()['stages'];

        $this->assertSame(['applied' => 2, 'interviewing' => 1, 'offer' => 0], array_column($stages, 'count', 'stage'));
        $this->assertSame(route('applications.index', ['stage' => 'applied'], absolute: false), $stages[0]['url']);
    }

    public function test_new_matches_are_what_the_feed_would_show_as_new_and_looking_does_not_count_as_a_visit(): void
    {
        $version = app(CreatePreset::class)($this->admin->tenant_id, $this->admin->id, [
            'name' => 'PHP backend',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php']],
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ], priority: 100);
        app(ActivatePresetVersion::class)($version->presetId, $version->id);
        $this->record($this->newRun(), ['externalId' => 'old', 'title' => 'PHP Developer']);

        $this->assertFalse($this->mySearch()['newMatches']['hasVisited']);

        $this->get(route('feed.index'));
        $this->clock->travelTo('2026-12-12 12:00:00');
        $this->record($this->newRun(), ['externalId' => 'new', 'title' => 'Platform Engineer', 'employerName' => 'Other Company', 'canonicalUrl' => 'https://jobs.example.test/offers/new']);

        foreach (range(1, 2) as $look) {
            $matches = $this->mySearch()['newMatches'];

            $this->assertSame(1, $matches['count'], "look {$look}");
            $this->assertSame(['Platform Engineer'], array_column($matches['best'], 'title'));
            $this->assertSame(route('feed.index', ['new' => '1'], absolute: false), $matches['url']);
        }

        $this->assertNull($this->admin->refresh()->feed_previous_visited_at);
        $this->assertSame(['Platform Engineer'], array_column($this->get($matches['url'])->viewData('page')['props']['items'], 'title'));
    }
}

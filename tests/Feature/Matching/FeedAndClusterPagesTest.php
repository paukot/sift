<?php

namespace Tests\Feature\Matching;

use App\Models\User;
use App\Modules\Deduplication\Application\AssignListingToCluster;
use App\Modules\Deduplication\Application\SyncClusterActivity;
use App\Modules\Deduplication\Domain\DecisionType;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterMemberRecord;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Listings\Application\Data\ObservedSalary;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Domain\SalaryPeriod;
use App\Modules\Listings\Domain\TaxBasis;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Matching\Application\Data\PresetVersion;
use App\Modules\Matching\Infrastructure\Models\ClusterFeedItemRecord;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Sources\Infrastructure\Models\SourcePolicyRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\Support\RecordsListings;
use Tests\TestCase;

/**
 * The feed and the cluster detail page with its match explanation, on the real
 * path: recording a listing evaluates, clusters and projects it with the
 * synchronous test queue, and the pages read what that stored.
 */
class FeedAndClusterPagesTest extends TestCase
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
    private function activate(array $overrides = [], ?User $admin = null, int $priority = 100): PresetVersion
    {
        $admin ??= $this->admin;
        $version = app(CreatePreset::class)($admin->tenant_id, $admin->id, $this->document($overrides), priority: $priority);

        return app(ActivatePresetVersion::class)($version->presetId, $version->id);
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

    public function test_guests_cannot_see_the_feed_and_a_members_feed_holds_only_their_own_matches(): void
    {
        $this->activate();
        $this->listing('offer-1');
        $routes = [route('feed.index'), route('clusters.show', $this->clusterId())];

        $this->app['auth']->forgetGuards();
        foreach ($routes as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }

        $this->actingAs(User::factory()->create(['email' => 'member@sift.test']));
        $this->get(route('feed.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('items', 0));
        $this->get(route('clusters.show', $this->clusterId()))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('feed', null));
    }

    public function test_the_feed_lists_a_vacancy_once_with_its_score_salary_and_link_to_the_detail(): void
    {
        $this->activate();
        $this->listing('offer-1');

        $this->get(route('feed.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Feed/Index')
                ->has('items', 1)
                ->where('items.0.title', 'Senior PHP Developer')
                ->where('items.0.employerName', 'Acme Sp. z o.o.')
                ->where('items.0.presetName', 'PHP backend')
                ->where('items.0.workMode', 'hybrid')
                ->where('items.0.sourceCount', 1)
                ->where('items.0.isClosed', false)
                ->where('items.0.salary', fn (string $salary): bool => str_starts_with($salary, 'up to ') && str_contains($salary, 'PLN') && str_ends_with($salary, 'month'))
                ->where('items.0.urls.show', route('clusters.show', $this->clusterId(), absolute: false))
                ->where('pagination.nextUrl', null)
                ->where('pagination.firstUrl', null)
                ->where('urls.feed', '/feed')
            );
    }

    public function test_an_empty_feed_renders_with_every_filter_option_still_available(): void
    {
        $this->get(route('feed.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Feed/Index')
                ->has('items', 0)
                ->where('filters.minScore', '')
                ->where('filters.closed', false)
                ->has('options.workModes', 3)
                ->has('options.seniorities')
            );
    }

    public function test_the_feed_never_shows_the_vacancies_of_someone_elses_presets(): void
    {
        $other = User::factory()->create();
        $this->activate([], $other);
        $this->listing('offer-1');

        $this->get(route('feed.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('items', 0)->has('options.presets', 0));
    }

    public function test_filters_are_read_from_the_url_applied_and_echoed_back(): void
    {
        $this->activate();
        $this->listing('remote-one', ['title' => 'Remote Laravel Engineer', 'workMode' => ListingWorkMode::Remote]);
        $this->listing('hybrid-one', ['title' => 'Hybrid PHP Engineer']);

        $this->get(route('feed.index', ['work_mode' => ['remote']]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('items', 1)
                ->where('items.0.title', 'Remote Laravel Engineer')
                ->where('filters.workMode', ['remote'])
            );

        $this->get(route('feed.index', ['q' => 'hybrid']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('items', 1)
                ->where('items.0.title', 'Hybrid PHP Engineer')
                ->where('filters.q', 'hybrid')
            );

        $this->get(route('feed.index', ['salary' => '0']))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('items', 0)->where('filters.salary', '0'));

        $this->get(route('feed.index', ['min_score' => '100', 'source' => $this->source->code, 'salary' => '1']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('filters.minScore', '100')
                ->where('filters.source', $this->source->code)
                ->where('filters.salary', '1')
            );

        $this->get(route('feed.index', ['source' => 'no_such_source']))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('items', 0));
    }

    public function test_an_invalid_filter_is_rejected_instead_of_silently_ignored(): void
    {
        foreach ([['min_score' => '101'], ['min_score' => 'high'], ['work_mode' => ['mars']], ['salary' => 'maybe'], ['preset' => 'not-a-uuid'], ['q' => str_repeat('x', 101)], ['source' => 'Bad Code!']] as $query) {
            $this->from(route('feed.index'))->get(route('feed.index', $query))->assertRedirect(route('feed.index'));
        }
    }

    public function test_the_feed_pages_with_a_cursor_that_leads_on_without_repeating_or_skipping(): void
    {
        $this->activate();
        for ($i = 1; $i <= 27; $i++) {
            $this->listing('offer-'.$i, ['title' => 'Role '.$i]);
        }

        $first = $this->get(route('feed.index'))->assertOk()->inertiaProps();
        $this->assertCount(25, $first['items']);
        $this->assertNotNull($first['pagination']['nextUrl']);
        $this->assertNull($first['pagination']['firstUrl']);

        $second = $this->get($first['pagination']['nextUrl'])->assertOk()->inertiaProps();
        $this->assertCount(2, $second['items']);
        $this->assertNull($second['pagination']['nextUrl']);
        $this->assertSame(route('feed.index', absolute: false), $second['pagination']['firstUrl']);

        $ids = array_merge(array_column($first['items'], 'clusterId'), array_column($second['items'], 'clusterId'));
        $this->assertCount(27, array_unique($ids));
    }

    public function test_the_feed_page_size_is_chosen_with_per_page_and_every_link_keeps_it(): void
    {
        $this->activate();
        for ($i = 1; $i <= 12; $i++) {
            $this->listing('offer-'.$i, ['title' => 'Role '.$i]);
        }

        $first = $this->get(route('feed.index', ['per_page' => 10, 'min_score' => '1']))->assertOk()->inertiaProps();
        $this->assertCount(10, $first['items']);
        $this->assertSame(10, $first['pagination']['perPage']);
        $this->assertNull($first['pagination']['total']);
        $this->assertStringContainsString('per_page=10', $first['pagination']['nextUrl']);
        $this->assertStringContainsString('min_score=1', $first['pagination']['nextUrl']);

        $second = $this->get($first['pagination']['nextUrl'])->assertOk()->inertiaProps();
        $this->assertCount(2, $second['items']);
        $this->assertStringContainsString('per_page=10', $second['pagination']['firstUrl']);

        $this->get(route('feed.index', ['per_page' => 30]))->assertSessionHasErrors('per_page');
    }

    public function test_the_feed_sort_is_read_from_the_url_echoed_back_and_kept_by_every_link(): void
    {
        $this->activate();
        $this->listing('offer-1');

        $this->get(route('feed.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('filters.sort', 'score')
                ->where('options.sorts', [['value' => 'score', 'label' => 'Best match'], ['value' => 'newest', 'label' => 'Newest']])
            );

        $this->get(route('feed.index', ['sort' => 'newest']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('filters.sort', 'newest')
                ->where('urls.exportCsv', route('feed.export', ['sort' => 'newest', 'format' => 'csv'], absolute: false))
            );

        $this->get(route('feed.index', ['sort' => 'salary']))->assertSessionHasErrors('sort');
    }

    public function test_a_vacancy_opened_from_the_feed_leads_back_to_the_same_filters_and_page(): void
    {
        $this->activate();
        for ($i = 1; $i <= 12; $i++) {
            $this->listing('offer-'.$i, ['title' => 'Role '.$i]);
        }

        $first = $this->get(route('feed.index', ['per_page' => 10, 'sort' => 'newest']))->assertOk()->inertiaProps();
        $second = $this->get($first['pagination']['nextUrl'])->assertOk()->inertiaProps();

        $show = $second['items'][0]['urls']['show'];
        $this->assertStringContainsString('feed=', $show);

        $this->get($show)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Clusters/Show')
                ->where('urls.feed', fn (string $url): bool => str_starts_with($url, '/feed?')
                    && str_contains($url, 'sort=newest')
                    && str_contains($url, 'per_page=10')
                    && str_contains($url, 'cursor='))
            );
    }

    public function test_a_vacancy_opened_without_a_feed_leads_back_to_the_plain_feed_and_a_hostile_value_leads_nowhere_else(): void
    {
        $this->activate();
        $this->listing('offer-1');

        $this->get(route('clusters.show', $this->clusterId()))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('urls.feed', '/feed'));

        $this->get(route('clusters.show', ['cluster' => $this->clusterId(), 'feed' => str_repeat('a', 2001)]))->assertSessionHasErrors('feed');

        foreach (['https://evil.example/steal', '//evil.example', 'q=php&evil[]=1'] as $feed) {
            $response = $this->get(route('clusters.show', ['cluster' => $this->clusterId(), 'feed' => $feed]));

            $response->assertInertia(fn (AssertableInertia $page) => $page->where('urls.feed', fn (string $url): bool => str_starts_with($url, '/feed') && ! str_contains($url, 'evil.example')));
        }
    }

    public function test_the_next_link_keeps_the_filters(): void
    {
        $this->activate();
        for ($i = 1; $i <= 26; $i++) {
            $this->listing('offer-'.$i, ['title' => 'Role '.$i]);
        }

        $next = $this->get(route('feed.index', ['work_mode' => ['hybrid'], 'min_score' => '1']))->inertiaProps()['pagination']['nextUrl'];

        $this->assertIsString($next);
        $this->assertStringContainsString('work_mode%5B0%5D=hybrid', $next);
        $this->assertStringContainsString('min_score=1', $next);
        $this->assertStringContainsString('cursor=', $next);
    }

    public function test_a_tampered_cursor_sends_the_user_back_to_the_first_page_with_an_explanation(): void
    {
        $this->activate();
        $this->listing('offer-1');

        $this->get(route('feed.index', ['cursor' => 'garbage', 'work_mode' => ['hybrid']]))
            ->assertRedirect(route('feed.index', ['work_mode' => ['hybrid']]))
            ->assertSessionHas('error');
    }

    public function test_a_closed_vacancy_is_hidden_by_default_and_shown_on_request(): void
    {
        $this->activate();
        $this->listing('offer-1');
        SourceListing::query()->update(['lifecycle_status' => LifecycleStatus::Removed->value]);
        app(SyncClusterActivity::class)($this->clusterId());

        $this->get(route('feed.index'))->assertInertia(fn (AssertableInertia $page) => $page->has('items', 0));
        $this->get(route('feed.index', ['closed' => '1']))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('items', 1)
            ->where('items.0.isClosed', true)
            ->where('filters.closed', true));
    }

    public function test_the_cluster_page_lists_every_source_with_links_history_and_salary_context(): void
    {
        Queue::fake();
        $this->activate();
        $other = Source::factory()->create();
        SourcePolicyRecord::factory()->create(['source_id' => $other->id, 'attribution' => ['link_back_required' => true, 'show_source_name' => false]]);
        $this->listing('a');
        $this->record($this->newRun($other), ['externalId' => 'b', 'canonicalUrl' => 'https://other.example.test/b', 'sourceId' => $other->id]);
        $a = SourceListing::query()->where('external_id', 'a')->firstOrFail();
        $b = SourceListing::query()->where('external_id', 'b')->firstOrFail();
        $assignment = app(AssignListingToCluster::class)($a->id);
        $this->assertNotNull($assignment);
        JobClusterMemberRecord::factory()->create(['cluster_id' => $assignment->clusterId, 'source_listing_id' => $b->id, 'decision_type' => DecisionType::Manual]);

        $this->get(route('clusters.show', $assignment->clusterId))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Clusters/Show')
                ->where('cluster.id', $assignment->clusterId)
                ->where('cluster.title', 'Senior PHP Developer')
                ->where('cluster.employerName', 'Acme Sp. z o.o.')
                ->has('members', 2)
                ->where('members.0.listingId', $a->id)
                ->where('members.0.isRepresentative', true)
                ->where('members.0.sourceName', $this->source->name)
                ->where('members.0.externalUrl', 'https://jobs.example.test/a')
                ->where('members.0.urls.listing', route('listings.show', $a->id, absolute: false))
                ->where('members.0.skills.0.name', fn (string $name): bool => $name !== '')
                ->where('members.1.listingId', $b->id)
                ->where('members.1.isRepresentative', false)
                ->where('members.1.sourceName', 'Original listing')
                ->where('members.1.externalUrl', 'https://other.example.test/b')
                ->where('members.0.salaries.0.contractLabel', 'B2B')
                ->where('members.0.salaries.0.isExplicit', true)
                ->where('members.0.salaries.0.formatted', fn (string $text): bool => str_contains($text, 'PLN'))
            );
    }

    public function test_a_salary_without_a_stated_basis_or_period_says_why_it_cannot_be_compared(): void
    {
        $this->activate();
        $this->listing('offer-1', ['salaries' => [new ObservedSalary(1_000_000, null, 'PLN', SalaryPeriod::Unknown, TaxBasis::Unspecified, false, null, null)]]);

        $notes = $this->get(route('clusters.show', $this->clusterId()))->inertiaProps()['members'][0]['salaries'][0]['notes'];

        $this->assertCount(4, $notes);
        $this->assertStringContainsString('Inferred', $notes[0]);
        $this->assertStringContainsString('tax basis', $notes[1]);
        $this->assertStringContainsString('pay period', $notes[2]);
        $this->assertStringContainsString('one end', $notes[3]);
    }

    public function test_every_selecting_reason_and_component_is_explained_and_the_deciding_evaluation_is_marked(): void
    {
        $this->activate();
        $this->listing('offer-1');
        $feed = ClusterFeedItemRecord::query()->firstOrFail();

        $props = $this->get(route('clusters.show', $this->clusterId()))->assertOk()->inertiaProps();

        $this->assertSame($feed->score, $props['feed']['score']);
        $this->assertSame('PHP backend', $props['feed']['presetName']);
        $this->assertCount(1, $props['explanations']);
        $explanation = $props['explanations'][0];
        $this->assertSame('selected', $explanation['status']);
        $this->assertSame(1, $explanation['versionNumber']);
        $this->assertIsInt($explanation['eligibilityThreshold']);
        $evaluation = $explanation['evaluations'][0];
        $this->assertTrue($evaluation['eligible']);
        $this->assertTrue($evaluation['decidedFeed']);
        $this->assertSame($feed->best_evaluation_id, $evaluation['id']);
        $this->assertSame($feed->score, $evaluation['score']);
        $this->assertNotEmpty($evaluation['reasons']);
        $this->assertNotEmpty($evaluation['components']);
        $this->assertSame($evaluation['score'], max(0, min(100, $evaluation['componentPoints'] + $evaluation['adjustmentPoints'])));
        foreach ($evaluation['reasons'] as $reason) {
            $this->assertNotSame('', $reason['code']);
            $this->assertNotSame('', $reason['label']);
            $this->assertContains($reason['severity'], ['hard_failure', 'penalty', 'match', 'note']);
        }
        foreach ($evaluation['components'] as $component) {
            $this->assertNotSame('', $component['label']);
            $this->assertLessThanOrEqual($component['maxPoints'], $component['points']);
        }
    }

    public function test_a_preset_that_excludes_the_vacancy_is_explained_with_its_hard_failures(): void
    {
        $this->activate();
        $excluding = $this->activate(['name' => 'Onsite only', 'workModes' => ['onsite']], priority: 50);
        $this->listing('offer-1');

        $props = $this->get(route('clusters.show', $this->clusterId()))->assertOk()->inertiaProps();

        $this->assertCount(2, $props['explanations']);
        $byName = array_column($props['explanations'], null, 'presetName');
        $this->assertSame('selected', $byName['PHP backend']['status']);
        $this->assertSame('excluded', $byName['Onsite only']['status']);
        $this->assertSame($excluding->presetId, $byName['Onsite only']['presetId']);

        $evaluation = $byName['Onsite only']['evaluations'][0];
        $this->assertFalse($evaluation['eligible']);
        $this->assertFalse($evaluation['decidedFeed']);
        $failures = array_values(array_filter($evaluation['reasons'], static fn (array $reason): bool => $reason['severity'] === 'hard_failure'));
        $this->assertNotEmpty($failures);
        $this->assertNotSame('', $failures[0]['label']);
        $this->assertNotEmpty($failures[0]['evidence']);
    }

    public function test_a_vacancy_no_preset_selects_is_still_reachable_and_says_it_is_not_in_the_feed(): void
    {
        $this->activate(['name' => 'Onsite only', 'workModes' => ['onsite']]);
        $this->listing('offer-1');
        $this->assertSame(0, ClusterFeedItemRecord::query()->count());

        $this->get(route('clusters.show', $this->clusterId()))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('feed', null)
                ->where('explanations.0.status', 'excluded')
                ->has('members', 1)
            );
    }

    public function test_presets_without_an_active_version_or_without_evaluations_are_said_so(): void
    {
        $draft = app(CreatePreset::class)($this->admin->tenant_id, $this->admin->id, $this->document(['name' => 'Draft only']));
        $this->listing('offer-1');
        Queue::fake();
        $this->activate(['name' => 'Late one']);

        $byName = array_column($this->get(route('clusters.show', $this->clusterId()))->inertiaProps()['explanations'], null, 'presetName');

        $this->assertSame('no_active_version', $byName['Draft only']['status']);
        $this->assertNull($byName['Draft only']['versionNumber']);
        $this->assertSame([], $byName['Draft only']['evaluations']);
        $this->assertSame($draft->presetId, $byName['Draft only']['presetId']);
        $this->assertSame('not_evaluated', $byName['Late one']['status']);
    }

    public function test_the_explanation_only_covers_the_presets_of_the_signed_in_admin(): void
    {
        $other = User::factory()->create();
        $this->activate(['name' => 'Not mine'], $other);
        $this->activate(['name' => 'Mine']);
        $this->listing('offer-1');

        $names = array_column($this->get(route('clusters.show', $this->clusterId()))->inertiaProps()['explanations'], 'presetName');

        $this->assertSame(['Mine'], $names);
    }

    public function test_a_closed_cluster_says_so_and_does_not_offer_a_link_to_the_removed_listing(): void
    {
        $this->activate();
        $this->listing('offer-1');
        SourceListing::query()->update(['lifecycle_status' => LifecycleStatus::Removed->value]);
        app(SyncClusterActivity::class)($this->clusterId());

        $this->get(route('clusters.show', $this->clusterId()))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('cluster.isClosed', true)
                ->where('members.0.isLive', false)
                ->where('members.0.lifecycleStatus', 'removed')
                ->where('members.0.externalUrl', null)
                ->where('members.0.urls.listing', route('listings.show', SourceListing::query()->firstOrFail()->id, absolute: false))
            );
    }

    public function test_an_unknown_or_malformed_cluster_is_not_found(): void
    {
        $this->get(route('clusters.show', '00000000-0000-7000-8000-000000000000'))->assertNotFound();
        $this->get('/clusters/not-a-uuid')->assertNotFound();
    }

    public function test_source_text_is_never_rendered_as_html_and_unsafe_links_are_dropped(): void
    {
        $this->activate();
        $this->listing('offer-1', [
            'title' => 'PHP <script>alert("title")</script> Developer',
            'description' => '<img src=x onerror=alert(1)> Build things <script>alert("body")</script>',
            'employerName' => '<b onmouseover=alert(1)>Acme</b>',
            'canonicalUrl' => 'javascript:alert(document.cookie)',
        ]);

        $cluster = $this->get(route('clusters.show', $this->clusterId()));
        $cluster->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('members.0.externalUrl', null)
            ->where('members.0.title', 'PHP <script>alert("title")</script> Developer')
            ->where('members.0.description', fn (string $text): bool => str_contains($text, '<script>alert("body")</script>'))
        );

        foreach ([$cluster->getContent(), $this->get(route('feed.index'))->getContent()] as $html) {
            $this->assertIsString($html);
            $this->assertStringNotContainsString('<script>alert', $html);
            $this->assertStringNotContainsString('<img src=x', $html);
            $this->assertStringNotContainsString('<b onmouseover', $html);
            $this->assertStringNotContainsString('javascript:alert', $html);
        }
    }

    public function test_the_shared_navigation_points_to_the_feed(): void
    {
        $this->get(route('feed.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('urls.feed', '/feed'));
    }
}

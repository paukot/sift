<?php

namespace Tests\Feature\Analytics;

use App\Modules\Analytics\Infrastructure\Jobs\BuildDailyFactsJob;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AnalyticsFixtures;
use Tests\TestCase;

final class DashboardFiguresTest extends TestCase
{
    use AnalyticsFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMarket();
    }

    public function test_postings_and_vacancies_are_counted_differently_and_overlap_is_shown(): void
    {
        $this->recordMarket();
        $this->buildFacts();

        $this->assertSame(
            ['Active source listings' => 3, 'Active vacancies' => 2, 'Listings per vacancy' => 1.5],
            array_column($this->rows('overview', 'deduplication'), 'value', 'measure'),
        );
        $this->assertSame([['pair' => 'Board A + Board B', 'shared' => 1, 'either' => 2, 'jaccard' => 50]], $this->rows('sources', 'source_overlap'));

        $coverage = array_column($this->rows('sources', 'source_coverage'), null, 'source');
        $this->assertSame([1, 0], [$coverage['Board A']['listings'], $coverage['Board A']['only_here']]);
        $this->assertSame([2, 1], [$coverage['Board B']['listings'], $coverage['Board B']['only_here']]);
    }

    public function test_demand_shares_are_of_the_selected_vacancies_and_unknown_is_a_category(): void
    {
        $this->recordMarket();
        $this->buildFacts();

        $technologies = array_column($this->rows('demand', 'technologies'), null, 'technology');
        $this->assertSame([2, 100], [$technologies['PHP']['active'], $technologies['PHP']['share']]);
        $this->assertSame(['Laravel + PHP'], array_column($this->rows('demand', 'technology_pairs'), 'pair'));

        // Before the removal there were three vacancies, one of them naming no contract.
        $contracts = array_column($this->rows('overview', 'contract', ['to' => '2026-12-15']), 'active', 'value');
        $this->assertSame(1, $contracts['Unknown']);
    }

    public function test_filters_select_a_slice(): void
    {
        $this->recordMarket();
        $this->buildFacts();

        $modes = fn (array $filters): array => array_column($this->rows('overview', 'work_mode', $filters), 'active', 'value');

        $this->assertSame(['On-site' => 1], $modes(['seniority' => 'lead']));
        $this->assertSame([], $modes(['role' => 'frontend']));
        $this->assertSame(['Hybrid' => 1, 'On-site' => 1], $modes(['source' => 'board_b', 'basis' => 'listing']));
    }

    public function test_the_funnel_follows_each_preset_from_observation_to_the_owners_actions(): void
    {
        $preset = app(CreatePreset::class)($this->owner->tenant_id, $this->owner->id, [
            'name' => 'PHP backend',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php']],
            'eligibilityThreshold' => 40,
            'notificationThreshold' => 40,
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ]);
        app(ActivatePresetVersion::class)($preset->presetId, $preset->id);
        $this->recordMarket();
        $cluster = fn (string $name): string => (string) DB::table('job_cluster_members')->where('source_listing_id', $this->listings[$name])->whereNull('removed_at')->value('cluster_id');
        $this->post(route('workflow.status', $cluster('api-a')), ['status' => 'saved'])->assertSessionHasNoErrors();
        $this->post(route('workflow.status', $cluster('lead')), ['status' => 'dismissed', 'reason' => 'Office only'])->assertSessionHasNoErrors();
        $this->buildFacts();

        $funnel = $this->rows('funnel', 'funnel')[0];
        $this->assertSame(
            ['PHP backend', 4, 3, 2, 1, 1, 1],
            [$funnel['preset'], $funnel['listings'], $funnel['vacancies'], $funnel['eligible'], $funnel['seen'], $funnel['saved'], $funnel['dismissed']],
        );
        $this->assertGreaterThan(0, $funnel['median_hours_to_action']);
        $this->assertSame([['reason' => 'Office only', 'vacancies' => 1]], $this->rows('funnel', 'dismissals'));
        $this->assertNotEmpty($this->rows('funnel', 'exclusions'));
    }

    public function test_quality_names_what_is_unknown_and_where_a_source_was_not_observed(): void
    {
        $this->recordMarket();
        $this->runOn($this->source, '2026-12-11', IngestionRunStatus::Failed);
        $this->buildFacts();

        $known = array_column($this->rows('quality', 'known_fields'), null, 'field');
        $this->assertSame([2, 0], [$known['Salary']['known'], $known['Salary']['unknown']]);

        $this->get(route('analytics.index', ['from' => '2026-12-10', 'to' => '2026-12-20']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('context.sources.0.gapDays', 9)
                ->where('charts.0.notes.0', fn (string $note): bool => str_contains($note, 'Board A') && str_contains($note, 'not evidence')));
    }

    public function test_a_range_without_facts_has_no_charts_and_a_bad_range_is_refused(): void
    {
        $this->get(route('analytics.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('context.asOf', null)->has('charts', 0));

        $this->get(route('analytics.index', ['from' => '2026-12-12', 'to' => '2026-12-10']))->assertSessionHasErrors('from');
        $this->get(route('analytics.index', ['from' => '2024-01-01', 'to' => '2026-12-10']))->assertSessionHasErrors('from');
        $this->get(route('analytics.index', ['basis' => 'guess']))->assertSessionHasErrors('basis');
    }

    public function test_the_scheduled_build_queues_today_yesterday_and_days_never_built(): void
    {
        $this->recordMarket();
        $this->buildFacts('2026-12-10', '2026-12-15');
        Queue::fake();

        $this->assertSame(0, Artisan::call('analytics:build'));

        $queued = Queue::pushed(BuildDailyFactsJob::class)->map(fn (BuildDailyFactsJob $job): string => $job->date)->all();
        $this->assertSame(['2026-12-16', '2026-12-17', '2026-12-18', '2026-12-19', '2026-12-20'], $queued);
    }

    public function test_the_rebuild_command_refuses_a_value_that_is_not_a_day(): void
    {
        $this->assertSame(2, Artisan::call('analytics:rebuild', ['from' => '2026-02-30']));
        $this->assertSame(0, DB::table('analytics_days')->count());
    }

    /**
     * @param  array<string, string>  $filters
     * @return list<array<string, mixed>>
     */
    private function rows(string $section, string $chart, array $filters = []): array
    {
        $rows = [];
        $this->get(route('analytics.index', ['section' => $section, 'from' => '2026-12-10', 'to' => '2026-12-20', ...$filters]))
            ->assertInertia(function (AssertableInertia $page) use ($chart, &$rows): void {
                $found = array_column($page->toArray()['props']['charts'], 'rows', 'id');
                $this->assertArrayHasKey($chart, $found);
                $rows = $found[$chart];
            });

        return $rows;
    }
}

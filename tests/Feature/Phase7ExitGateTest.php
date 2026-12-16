<?php

namespace Tests\Feature;

use App\Modules\Analytics\Application\ResolveReportQuery;
use App\Modules\Ingestion\Domain\IngestionRunStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AnalyticsFixtures;
use Tests\TestCase;

/**
 * Phase 7 exit gate (docs/10 section 10 and docs/12 section 8):
 * - Sample fact rows reconcile to snapshot queries.
 * - Salary charts separate incompatible contexts, and every chart shows
 *   filters, sample size, basis, refresh time and source health.
 */
final class Phase7ExitGateTest extends TestCase
{
    use AnalyticsFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMarket();
        $this->recordMarket();
        $this->runOn($this->source, '2026-12-11', IngestionRunStatus::Succeeded);
        $this->runOn($this->source, '2026-12-12', IngestionRunStatus::Failed);
        $this->buildFacts();
    }

    public function test_fact_rows_reconcile_to_queries_over_snapshots_and_history(): void
    {
        foreach (['2026-12-10', '2026-12-15', '2026-12-16', '2026-12-17', '2026-12-20'] as $day) {
            $end = "{$day} 23:00:00+00";
            // Each live posting with the content and lifecycle it had when the day ended.
            $live = <<<'SQL'
                SELECT l.id, l.first_seen_at, m.cluster_id, (c.representative_listing_id = l.id) AS representative, coalesce(sn.work_mode, 'unknown') AS work_mode
                FROM source_listings l
                JOIN listing_snapshots sn ON sn.source_listing_id = l.id AND sn.valid_from < ? AND (sn.valid_to IS NULL OR sn.valid_to >= ?)
                JOIN job_cluster_members m ON m.source_listing_id = l.id AND m.removed_at IS NULL
                JOIN job_clusters c ON c.id = m.cluster_id
                WHERE NOT EXISTS (SELECT 1 FROM source_status_events e WHERE e.source_listing_id = l.id AND e.to_status = 'removed' AND e.occurred_at < ?)
                SQL;
            $expected = ['listing' => [], 'vacancy' => []];

            foreach (DB::select("SELECT work_mode, count(*) AS total FROM ({$live}) live GROUP BY 1 ORDER BY 1", [$end, $end, $end]) as $row) {
                $expected['listing'][$row->work_mode] = (int) $row->total;
            }

            // A vacancy counts once, with the work mode of its representative posting.
            $vacancies = "SELECT DISTINCT ON (cluster_id) work_mode FROM ({$live}) live ORDER BY cluster_id, representative DESC, first_seen_at, id";

            foreach (DB::select("SELECT work_mode, count(*) AS total FROM ({$vacancies}) vacancies GROUP BY 1 ORDER BY 1", [$end, $end, $end]) as $row) {
                $expected['vacancy'][$row->work_mode] = (int) $row->total;
            }

            $this->assertSame($expected['listing'], $this->activeByWorkMode($day, 'listing'), "{$day} listings");
            $this->assertSame($expected['vacancy'], $this->activeByWorkMode($day, 'vacancy'), "{$day} vacancies");
        }
    }

    public function test_history_uses_the_snapshot_and_lifecycle_of_the_day(): void
    {
        $this->assertSame(['hybrid' => 3], $this->activeByWorkMode('2026-12-12', 'listing'));
        $this->assertSame(['hybrid' => 2], $this->activeByWorkMode('2026-12-12', 'vacancy'));
        $this->assertSame(['hybrid' => 2, 'onsite' => 1], $this->activeByWorkMode('2026-12-16', 'listing'));
        // Board A turned remote on the 17th; the vacancy follows the representative posting.
        $this->assertSame(['hybrid' => 1, 'onsite' => 1, 'remote' => 1], $this->activeByWorkMode('2026-12-17', 'listing'));

        $flow = static fn (string $day): array => array_map(intval(...), (array) DB::table('daily_market_facts')
            ->where(['date' => $day, 'count_basis' => 'vacancy', 'source_code' => 'all'])
            ->selectRaw('sum(new_count) AS new, sum(removed_count) AS removed')->first());

        $this->assertSame(['new' => 2, 'removed' => 0], $flow('2026-12-10'));
        $this->assertSame(['new' => 0, 'removed' => 1], $flow('2026-12-16'));
    }

    public function test_a_day_without_a_successful_run_is_a_gap_and_rebuilding_changes_nothing(): void
    {
        $status = static fn (string $day): mixed => DB::table('daily_source_health')->where(['date' => $day, 'source_code' => 'board_a'])->value('status');

        $this->assertSame('ok', $status('2026-12-11'));
        $this->assertSame('gap', $status('2026-12-12'));
        $this->assertSame('pending', $status('2026-12-20'));

        $before = $this->allFacts();
        $this->buildFacts();

        $this->assertSame($before, $this->allFacts());
    }

    public function test_salaries_of_incompatible_contexts_are_never_combined(): void
    {
        $this->get(route('analytics.index', ['section' => 'salary', 'from' => '2026-12-10', 'to' => '2026-12-20']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('charts.0.id', 'salary_contexts')
                ->has('charts.0.rows', 2)
                ->where('charts.0.sample', 2)
                ->where('charts.0.rows', fn ($rows): bool => tap($rows->map(fn ($row): array => [$row['context'], $row['median'], $row['sample']])->sort()->values()->all(), function (array $contexts): void {
                    $this->assertSame([
                        ['B2B · PLN · per month · net + VAT', 24000, 1],
                        ['Employment contract · PLN · per month · gross', 20000, 1],
                    ], $contexts);
                }) !== []));
    }

    public function test_every_dashboard_states_what_its_charts_are_measured_from(): void
    {
        foreach (ResolveReportQuery::sections() as $section) {
            $this->get(route('analytics.index', ['section' => $section, 'from' => '2026-12-10', 'to' => '2026-12-20', 'basis' => 'listing']))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->component('Analytics/Index')
                    ->where('filters.from', '2026-12-10')
                    ->where('filters.to', '2026-12-20')
                    ->where('filters.basis', 'listing')
                    ->where('context.asOf', '2026-12-20')
                    ->where('context.timezone', 'Europe/Warsaw')
                    ->where('context.basisLabel', 'source listings')
                    ->where('context.refreshedAt', '2026-12-20T12:00:00+00:00')
                    ->where('context.sources.0.code', 'board_a')
                    ->where('charts', fn ($charts): bool => $charts->isNotEmpty()
                        && $charts->every(fn ($chart): bool => is_int($chart['sample']) && $chart['sampleOf'] !== '')));
        }
    }

    /**
     * @return array<string, int>
     */
    private function activeByWorkMode(string $day, string $basis): array
    {
        return DB::table('daily_market_facts')
            ->where(['date' => $day, 'count_basis' => $basis, 'source_code' => 'all'])
            ->groupBy('work_mode')->orderBy('work_mode')->havingRaw('sum(active_count) > 0')
            ->selectRaw('work_mode, sum(active_count) AS active')
            ->pluck('active', 'work_mode')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
    }

    /**
     * @return array<string, list<string>>
     */
    private function allFacts(): array
    {
        $facts = [];

        foreach (['daily_market_facts', 'daily_term_facts', 'daily_salary_facts', 'daily_source_health'] as $table) {
            $facts[$table] = DB::table($table)->get()
                ->map(static fn (object $row): string => (string) json_encode($row))
                ->all();
            sort($facts[$table]);
        }

        return $facts;
    }
}

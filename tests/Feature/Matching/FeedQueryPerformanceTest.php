<?php

namespace Tests\Feature\Matching;

use App\Models\User;
use App\Modules\Matching\Application\Data\FeedCriteria;
use App\Modules\Matching\Application\FeedQuery;
use App\Modules\Matching\Infrastructure\Models\ClusterFeedItemRecord;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A smoke test of the feed query on a large projection (docs/12, section 8:
 * p95 below 500 ms). The rows are inserted in bulk and share their referenced
 * listing, snapshot and evaluation, which the query never touches.
 */
class FeedQueryPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private const ROWS = 100_000;

    private const CHUNK = 1000;

    private const BUDGET_MS = 500.0;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $seed = ClusterFeedItemRecord::factory()->create(['user_id' => $this->user->id]);
        $this->bulkInsert($seed);
    }

    private function bulkInsert(ClusterFeedItemRecord $seed): void
    {
        mt_srand(20261215);
        $modes = ['remote', 'hybrid', 'onsite'];
        $levels = ['junior', 'mid', 'senior'];
        $sources = ['just_join_it', 'no_fluff_jobs', 'bulldogjob', 'the_protocol'];
        $cities = ['warszawa', 'krakow', 'wroclaw', 'gdansk'];

        for ($offset = 0; $offset < self::ROWS; $offset += self::CHUNK) {
            $clusters = [];
            $items = [];

            for ($i = 0; $i < self::CHUNK; $i++) {
                $clusterId = (string) Str::uuid7();
                $clusters[] = [
                    'id' => $clusterId,
                    'representative_listing_id' => $seed->representative_listing_id,
                    'status' => 'active',
                    'first_seen_at' => '2026-12-01 00:00:00+00',
                    'last_active_at' => '2026-12-01 00:00:00+00',
                    'created_at' => '2026-12-01 00:00:00+00',
                    'updated_at' => '2026-12-01 00:00:00+00',
                ];
                $multi = ($offset + $i) % 5 === 0;
                $firstSource = $sources[mt_rand(0, 3)];
                $secondSource = $sources[(array_search($firstSource, $sources, true) + 1) % 4];
                $title = 'Developer '.mt_rand(1, 500);
                $employer = 'Company '.mt_rand(1, 300);
                $items[] = [
                    'id' => (string) Str::uuid7(),
                    'user_id' => $this->user->id,
                    'cluster_id' => $clusterId,
                    'representative_listing_id' => $seed->representative_listing_id,
                    'representative_snapshot_id' => $seed->representative_snapshot_id,
                    'best_evaluation_id' => $seed->best_evaluation_id,
                    'preset_id' => $seed->preset_id,
                    'preset_version_id' => $seed->preset_version_id,
                    'preset_name' => 'PHP backend',
                    'score' => mt_rand(40, 100),
                    'published_at' => mt_rand(0, 9) === 0 ? null : date('Y-m-d H:i:sP', 1_796_000_000 + mt_rand(0, 30) * 86_400),
                    'first_seen_at' => date('Y-m-d H:i:sP', 1_796_000_000 + mt_rand(0, 30) * 86_400),
                    'material_change_at' => null,
                    'cluster_status' => 'active',
                    'workflow_status' => mt_rand(0, 4) === 0 ? 'seen' : 'new',
                    'source_count' => $multi ? 2 : 1,
                    'source_codes' => json_encode($multi ? [$firstSource, $secondSource] : [$firstSource]),
                    'title' => $title,
                    'employer_name' => $employer,
                    'family_key' => hash('sha256', $employer.'|'.$title),
                    'role_code' => 'backend',
                    'seniority_code' => $levels[mt_rand(0, 2)],
                    'work_mode' => $modes[mt_rand(0, 2)],
                    'has_salary' => mt_rand(0, 1) === 1,
                    'salary_max_minor' => null,
                    'salary_currency' => null,
                    'salary_period' => null,
                    'technologies' => json_encode(mt_rand(0, 1) === 1 ? ['php', 'laravel'] : ['java']),
                    'cities' => json_encode([$cities[mt_rand(0, 3)]]),
                    'contract_types' => json_encode(mt_rand(0, 2) === 0 ? ['employment'] : ['b2b']),
                    'projection_version' => 'feed-1',
                    'projected_at' => '2026-12-15 12:00:00+00',
                ];
            }

            DB::table('job_clusters')->insert($clusters);
            DB::table('cluster_feed_items')->insert($items);
        }

        DB::statement('ANALYZE cluster_feed_items');
    }

    public function test_the_p95_of_mixed_feed_queries_stays_below_the_budget(): void
    {
        $query = app(FeedQuery::class);
        $criteria = [
            new FeedCriteria,
            new FeedCriteria(minScore: 80),
            new FeedCriteria(workModes: ['remote', 'hybrid'], seniorityCodes: ['senior']),
            new FeedCriteria(sourceCode: 'the_protocol', hasSalary: true),
            new FeedCriteria(workflowStatuses: ['new'], minScore: 70, workModes: ['remote']),
            new FeedCriteria(text: 'developer 42'),
            new FeedCriteria(technologies: ['php', 'laravel']),
            new FeedCriteria(cities: ['warszawa', 'krakow'], contractTypes: ['employment']),
            new FeedCriteria(onlyNew: true, since: new DateTimeImmutable('@1797000000')),
        ];
        $timings = [];

        foreach ($criteria as $filters) {
            $cursor = null;

            for ($page = 0; $page < 8; $page++) {
                $start = hrtime(true);
                $result = $query($this->user->id, $filters->grouped(), $cursor, 25);
                $timings[] = (hrtime(true) - $start) / 1_000_000;
                $cursor = $result->nextCursor;

                if ($cursor === null) {
                    break;
                }
            }
        }

        sort($timings);
        $p95 = $timings[(int) ceil(0.95 * count($timings)) - 1];

        $this->assertGreaterThanOrEqual(30, count($timings));
        $this->assertLessThan(self::BUDGET_MS, $p95, sprintf('feed p95 %.1f ms over %d queries', $p95, count($timings)));
    }

    public function test_paging_deep_into_the_feed_costs_about_the_same_as_the_first_page(): void
    {
        $query = app(FeedQuery::class);
        $cursor = null;

        for ($page = 0; $page < 400; $page++) {
            $cursor = $query($this->user->id, new FeedCriteria, $cursor, 25)->nextCursor;
        }

        $this->assertNotNull($cursor);

        $start = hrtime(true);
        $deep = $query($this->user->id, new FeedCriteria, $cursor, 25);
        $elapsed = (hrtime(true) - $start) / 1_000_000;

        $this->assertCount(25, $deep->items);
        $this->assertLessThan(self::BUDGET_MS, $elapsed);
    }
}

<?php

namespace Tests\Feature\Analytics;

use App\Models\User;
use App\Modules\Analytics\Application\Contracts\FactStore;
use App\Modules\Analytics\Domain\ReportSection;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Shared\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\FrozenClock;
use Tests\TestCase;

/**
 * The dashboard budget of docs/12, section 11: p95 below 2 seconds at 100,000
 * source listings. The test profile is one day of facts built for real from a
 * varied stock, repeated over the default 30 day range.
 */
final class DashboardPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private const LISTINGS = 100_000;

    private const BUDGET_MS = 2_000.0;

    private const AT = '2026-12-11 12:00:00+00';

    public function test_every_dashboard_stays_within_the_budget_over_100000_listings(): void
    {
        $this->app->instance(Clock::class, new FrozenClock('2026-12-11 18:00:00'));
        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        config(['sift.owner.email' => 'owner@sift.test']);
        $this->actingAs(User::factory()->owner()->create(['email' => 'owner@sift.test']));
        $this->seedStock(Source::factory()->create()->id);

        $start = hrtime(true);
        app(FactStore::class)->rebuildDay('2026-12-11', new DateTimeImmutable('2026-12-10 23:00:00+00'), new DateTimeImmutable('2026-12-11 23:00:00+00'), new DateTimeImmutable(self::AT));
        $buildSeconds = (hrtime(true) - $start) / 1_000_000_000;
        $this->repeatOverTheRange();

        $timings = [];

        foreach (ReportSection::cases() as $section) {
            for ($i = 0; $i < 3; $i++) {
                $start = hrtime(true);
                $this->get('/analytics?section='.$section->value)->assertOk();
                $timings[$section->value.' #'.$i] = (hrtime(true) - $start) / 1_000_000;
            }
        }

        arsort($timings);
        $p95 = array_values($timings)[(int) floor(0.05 * count($timings))];
        $report = sprintf('dashboards p95 %.0f ms (slowest %s), one day built in %.1f s', $p95, array_key_first($timings), $buildSeconds);
        fwrite(STDERR, PHP_EOL.'[FEAT-801 perf] '.$report.PHP_EOL);

        $this->assertLessThan(self::BUDGET_MS, $p95, $report);
        // The hourly build job may run for 75 seconds.
        $this->assertLessThan(75.0, $buildSeconds, $report);
    }

    private function repeatOverTheRange(): void
    {
        foreach (['analytics_days', 'daily_market_facts', 'daily_term_facts', 'daily_salary_facts', 'daily_source_health'] as $table) {
            $columns = DB::getSchemaBuilder()->getColumnListing($table);
            $selected = implode(', ', array_map(static fn (string $column): string => $column === 'date' ? 'date - day' : $column, $columns));
            DB::statement("INSERT INTO {$table} (".implode(', ', $columns).") SELECT {$selected} FROM {$table} CROSS JOIN generate_series(1, 29) AS day");
            DB::statement("ANALYZE {$table}");
        }
    }

    private function seedStock(string $sourceId): void
    {
        $at = self::AT;
        $term = static fn (string $type, string $code): string => (string) DB::table('taxonomy_terms')->where('type', $type)->where('code', $code)->value('id');

        DB::statement("
            INSERT INTO source_listings (id, source_id, external_id, canonical_url, lifecycle_status, first_seen_at, last_seen_at, created_at, updated_at)
            SELECT md5('listing-' || g)::uuid, ?, 'bulk-' || g, 'https://jobs.example.test/bulk/' || g, 'active',
                   '{$at}'::timestamptz - (g % 30) * interval '1 day', '{$at}', '{$at}', '{$at}'
            FROM generate_series(1, ?) AS g
        ", [$sourceId, self::LISTINGS]);

        DB::statement("
            INSERT INTO listing_snapshots (id, source_listing_id, snapshot_number, observed_at, valid_from, adapter_version, parser_version,
                normalizer_version, dictionary_version, hash_version, content_hash, title, normalized_title, role_term_id, seniority_term_id,
                work_mode, policy_version, created_at, updated_at)
            SELECT md5('snapshot-' || g)::uuid, md5('listing-' || g)::uuid, 1, '{$at}'::timestamptz - (g % 30) * interval '1 day',
                   '{$at}'::timestamptz - (g % 30) * interval '1 day', 'adapter-1', 'parser-1', 'normalizer-1', 'core-2', 'hash-1',
                   md5('content-' || g), 'Developer ' || g, 'developer ' || g,
                   CASE WHEN g % 4 = 0 THEN ?::uuid ELSE ?::uuid END, CASE WHEN g % 3 = 0 THEN ?::uuid ELSE ?::uuid END,
                   (ARRAY['remote', 'hybrid', 'onsite'])[1 + g % 3], 1, '{$at}', '{$at}'
            FROM generate_series(1, ?) AS g
        ", [$term('role', 'frontend'), $term('role', 'backend'), $term('seniority', 'senior'), $term('seniority', 'mid'), self::LISTINGS]);

        DB::statement("
            INSERT INTO snapshot_terms (id, snapshot_id, term_id, relation, requirement, confidence, created_at, updated_at)
            SELECT md5(skill.code || '-' || g)::uuid, md5('snapshot-' || g)::uuid, skill.id, 'skill', 'required', 90, '{$at}', '{$at}'
            FROM generate_series(1, ?) AS g
            JOIN (SELECT id, code, row_number() OVER (ORDER BY code) AS n FROM taxonomy_terms WHERE type = 'technology') AS skill
              ON skill.n IN (1 + g % 7, 8 + g % 11)
        ", [self::LISTINGS]);

        DB::statement("
            INSERT INTO salary_ranges (id, snapshot_id, amount_min_minor, amount_max_minor, currency, period, tax_basis, is_explicit, created_at, updated_at)
            SELECT md5('salary-' || g)::uuid, md5('snapshot-' || g)::uuid, 1000000 + (g % 97) * 25000, 3600000 + (g % 89) * 25000,
                   'PLN', 'month', CASE WHEN g % 2 = 0 THEN 'gross' ELSE 'net_plus_vat' END, true, '{$at}', '{$at}'
            FROM generate_series(1, ?) AS g WHERE g % 3 <> 0
        ", [self::LISTINGS]);

        DB::statement("
            INSERT INTO job_clusters (id, representative_listing_id, status, first_seen_at, last_active_at, created_at, updated_at)
            SELECT md5('cluster-' || g)::uuid, md5('listing-' || g)::uuid, 'active', '{$at}', '{$at}', '{$at}', '{$at}'
            FROM generate_series(1, ?) AS g
        ", [self::LISTINGS]);

        DB::statement("
            INSERT INTO job_cluster_members (id, cluster_id, source_listing_id, decision_type, rule_version, added_at)
            SELECT md5('member-' || g)::uuid, md5('cluster-' || g)::uuid, md5('listing-' || g)::uuid, 'exact', 'cluster-1', '{$at}'
            FROM generate_series(1, ?) AS g
        ", [self::LISTINGS]);

        foreach (['source_listings', 'listing_snapshots', 'snapshot_terms', 'salary_ranges', 'job_clusters', 'job_cluster_members'] as $table) {
            DB::statement("ANALYZE {$table}");
        }
    }
}

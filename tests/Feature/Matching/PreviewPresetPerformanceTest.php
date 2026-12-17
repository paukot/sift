<?php

namespace Tests\Feature\Matching;

use App\Modules\Matching\Application\PreviewPreset;
use App\Modules\Sources\Infrastructure\Models\Source;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A smoke test of the preset preview on a large stock (docs/12, section 8:
 * below 10 seconds over 100,000 current snapshots). The stock is generated
 * inside PostgreSQL, so building it costs little and the measurement is the
 * preview itself: reading the snapshots in chunks and evaluating each one.
 *
 * The stock is varied on purpose. Work modes, roles, seniorities, skills and
 * salaries differ from row to row, so the evaluator takes every branch and the
 * preview has real inclusions, exclusions and samples to keep.
 */
class PreviewPresetPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOTS = 100_000;

    private const BUDGET_MS = 10_000.0;

    private const AT = '2026-12-11 12:00:00+00';

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->seedStock(Source::factory()->create()->id);
    }

    private function termId(string $type, string $code): string
    {
        return (string) DB::table('taxonomy_terms')->where('type', $type)->where('code', $code)->value('id');
    }

    private function seedStock(string $sourceId): void
    {
        $backend = $this->termId('role', 'backend');
        $frontend = $this->termId('role', 'frontend');
        $senior = $this->termId('seniority', 'senior');
        $mid = $this->termId('seniority', 'mid');
        $php = $this->termId('technology', 'php');
        $laravel = $this->termId('technology', 'laravel');
        $java = $this->termId('technology', 'java');
        $at = self::AT;

        DB::statement("
            INSERT INTO source_listings (id, source_id, external_id, canonical_url, lifecycle_status, published_at, first_seen_at, last_seen_at, created_at, updated_at)
            SELECT md5('listing-' || g)::uuid, ?, 'bulk-' || g, 'https://jobs.example.test/bulk/' || g, 'active',
                   '{$at}'::timestamptz - (g % 30) * interval '1 day', '{$at}', '{$at}', '{$at}', '{$at}'
            FROM generate_series(1, ?) AS g
        ", [$sourceId, self::SNAPSHOTS]);

        DB::statement("
            INSERT INTO listing_snapshots (id, source_listing_id, snapshot_number, observed_at, valid_from, adapter_version, parser_version, normalizer_version,
                                           dictionary_version, hash_version, content_hash, title, normalized_title, role_term_id, seniority_term_id, work_mode,
                                           published_at, policy_version, created_at, updated_at)
            SELECT md5('snapshot-' || g)::uuid, md5('listing-' || g)::uuid, 1, '{$at}', '{$at}', 'adapter-1', 'parser-1', 'normalizer-1',
                   'core-3', 'hash-1', md5('content-' || g) || md5('hash-' || g), 'Developer ' || g, 'developer ' || g,
                   CASE WHEN g % 4 = 0 THEN ?::uuid ELSE ?::uuid END, CASE WHEN g % 3 = 0 THEN ?::uuid ELSE ?::uuid END,
                   (ARRAY['remote', 'hybrid', 'onsite'])[1 + g % 3],
                   '{$at}'::timestamptz - (g % 30) * interval '1 day', 1, '{$at}', '{$at}'
            FROM generate_series(1, ?) AS g
        ", [$frontend, $backend, $senior, $mid, self::SNAPSHOTS]);

        DB::statement("
            INSERT INTO snapshot_terms (id, snapshot_id, term_id, relation, requirement, confidence, created_at, updated_at)
            SELECT md5('php-' || g)::uuid, md5('snapshot-' || g)::uuid, CASE WHEN g % 2 = 0 THEN ?::uuid ELSE ?::uuid END, 'skill',
                   CASE WHEN g % 5 = 0 THEN 'mentioned' ELSE 'required' END, 90, '{$at}', '{$at}'
            FROM generate_series(1, ?) AS g
        ", [$php, $java, self::SNAPSHOTS]);

        DB::statement("
            INSERT INTO snapshot_terms (id, snapshot_id, term_id, relation, requirement, confidence, created_at, updated_at)
            SELECT md5('laravel-' || g)::uuid, md5('snapshot-' || g)::uuid, ?::uuid, 'skill', 'preferred', 85, '{$at}', '{$at}'
            FROM generate_series(1, ?) AS g WHERE g % 4 = 0
        ", [$laravel, self::SNAPSHOTS]);

        DB::statement("
            INSERT INTO salary_ranges (id, snapshot_id, amount_min_minor, amount_max_minor, currency, period, tax_basis, is_explicit, created_at, updated_at)
            SELECT md5('salary-' || g)::uuid, md5('snapshot-' || g)::uuid, 1500000 + (g % 20) * 100000, 2200000 + (g % 20) * 100000, 'PLN', 'month', 'net_plus_vat', true, '{$at}', '{$at}'
            FROM generate_series(1, ?) AS g WHERE g % 3 <> 0
        ", [self::SNAPSHOTS]);

        DB::statement('ANALYZE source_listings');
        DB::statement('ANALYZE listing_snapshots');
        DB::statement('UPDATE source_listings AS listing SET current_snapshot_id = snapshot.id FROM listing_snapshots AS snapshot WHERE snapshot.source_listing_id = listing.id');
        DB::statement('ANALYZE source_listings');
        DB::statement('ANALYZE snapshot_terms');
        DB::statement('ANALYZE salary_ranges');
    }

    /**
     * @return array<string, mixed>
     */
    private function document(): array
    {
        return [
            'name' => 'PHP backend',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php'], 'preferred' => ['laravel']],
            'seniority' => ['mid', 'senior'],
            'workModes' => ['remote', 'hybrid'],
            'salaryFloors' => [['amount' => 20000, 'currency' => 'PLN', 'period' => 'month', 'taxBasis' => 'net_plus_vat', 'contract' => 'b2b']],
            'unknownPolicies' => ['salary' => 'penalize', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ];
    }

    public function test_previewing_a_configuration_over_100000_current_snapshots_stays_below_the_budget(): void
    {
        $this->assertSame(self::SNAPSHOTS, DB::table('source_listings')->whereNotNull('current_snapshot_id')->count());

        $start = hrtime(true);
        $preview = app(PreviewPreset::class)->forDocument($this->document());
        $elapsed = (hrtime(true) - $start) / 1_000_000;

        $this->assertSame(self::SNAPSHOTS, $preview->evaluatedCount);
        $this->assertGreaterThan(0, $preview->eligibleCount);
        $this->assertGreaterThan(0, $preview->excludedCount);
        $this->assertSame(self::SNAPSHOTS, $preview->eligibleCount + $preview->excludedCount);
        $this->assertCount(PreviewPreset::SAMPLE_SIZE, $preview->includedSamples);
        $this->assertCount(PreviewPreset::SAMPLE_SIZE, $preview->excludedSamples);
        $this->assertLessThan(self::BUDGET_MS, $elapsed, sprintf('preview of %d snapshots took %.0f ms', self::SNAPSHOTS, $elapsed));
    }
}

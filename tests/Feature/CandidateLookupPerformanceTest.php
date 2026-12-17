<?php

namespace Tests\Feature;

use App\Modules\Deduplication\Application\CandidateFinder;
use App\Modules\Sources\Infrastructure\Models\Source;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Measures blocking-key candidate lookup for 1,000 listings across a 100,000-
 * listing stock generated inside PostgreSQL (no all-pairs comparison).
 */
final class CandidateLookupPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private const LISTINGS = 100_000;

    private const LOOKUPS = 1_000;

    private const BUDGET_MS = 5_000.0;

    private const AT = '2026-12-11 12:00:00+00';

    /** @var list<string> */
    private array $sampleListingIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $sourceA = Source::factory()->create(['code' => 'just_join_it'])->id;
        $sourceB = Source::factory()->create(['code' => 'no_fluff_jobs'])->id;
        $at = self::AT;

        DB::statement("
            INSERT INTO source_listings (id, source_id, external_id, canonical_url, lifecycle_status, published_at, first_seen_at, last_seen_at, created_at, updated_at)
            SELECT md5('dedup-listing-' || g)::uuid,
                   CASE WHEN g % 2 = 0 THEN ?::uuid ELSE ?::uuid END,
                   'bulk-' || g,
                   'https://jobs.example.test/dedup/' || g,
                   'active',
                   '{$at}'::timestamptz, '{$at}', '{$at}', '{$at}', '{$at}'
            FROM generate_series(1, ?) AS g
        ", [$sourceA, $sourceB, self::LISTINGS]);

        DB::statement("
            INSERT INTO listing_snapshots (id, source_listing_id, snapshot_number, observed_at, valid_from, adapter_version, parser_version, normalizer_version,
                                           dictionary_version, hash_version, content_hash, title, normalized_title, work_mode, published_at, policy_version, created_at, updated_at)
            SELECT md5('dedup-snap-' || g)::uuid,
                   md5('dedup-listing-' || g)::uuid,
                   1, '{$at}', '{$at}', 'adapter-1', 'parser-1', 'normalizer-1',
                   'core-3', 'hash-1', md5('dedup-content-' || g) || md5('h-' || g),
                   'Developer ' || g, 'developer ' || g, 'remote',
                   '{$at}'::timestamptz, 1, '{$at}', '{$at}'
            FROM generate_series(1, ?) AS g
        ", [self::LISTINGS]);

        DB::statement('ANALYZE source_listings');
        DB::statement('ANALYZE listing_snapshots');
        DB::statement('UPDATE source_listings AS l SET current_snapshot_id = s.id FROM listing_snapshots AS s WHERE s.source_listing_id = l.id');

        // Two blocking keys per listing: emp_title pairs every (2k-1, 2k) cross-source;
        // every 500th listing falls into an oversized agency block of 200 rows.
        DB::statement("
            INSERT INTO listing_blocking_keys (id, source_listing_id, snapshot_id, source_id, version, key_kind, key_hash, created_at)
            SELECT md5('bk-pair-' || g)::uuid,
                   md5('dedup-listing-' || g)::uuid,
                   md5('dedup-snap-' || g)::uuid,
                   CASE WHEN g % 2 = 0 THEN ?::uuid ELSE ?::uuid END,
                   'blocking-1',
                   'emp_title',
                   md5('pair-' || ((g + 1) / 2)) || md5('pad-' || ((g + 1) / 2)),
                   '{$at}'::timestamptz
            FROM generate_series(1, ?) AS g
        ", [$sourceA, $sourceB, self::LISTINGS]);

        DB::statement("
            INSERT INTO listing_blocking_keys (id, source_listing_id, snapshot_id, source_id, version, key_kind, key_hash, created_at)
            SELECT md5('bk-big-' || g)::uuid,
                   md5('dedup-listing-' || g)::uuid,
                   md5('dedup-snap-' || g)::uuid,
                   CASE WHEN g % 2 = 0 THEN ?::uuid ELSE ?::uuid END,
                   'blocking-1',
                   'emp_role_loc',
                   md5('giant-agency') || md5('pad'),
                   '{$at}'::timestamptz
            FROM generate_series(1, ?) AS g
            WHERE g % 500 = 0
        ", [$sourceA, $sourceB, self::LISTINGS]);

        DB::statement('ANALYZE source_listings');
        DB::statement('ANALYZE listing_snapshots');
        DB::statement('ANALYZE listing_blocking_keys');
        DB::statement('ANALYZE dedup_overrides');

        $rows = DB::table('source_listings')
            ->orderBy('id')
            ->limit(self::LOOKUPS)
            ->pluck('id');

        $this->sampleListingIds = array_values(array_map(static fn (mixed $id): string => (string) $id, $rows->all()));
    }

    public function test_candidate_lookup_for_1000_listings_across_100000_stock_stays_within_budget(): void
    {
        $this->assertCount(self::LOOKUPS, $this->sampleListingIds);

        /** @var CandidateFinder $finder */
        $finder = app(CandidateFinder::class);

        $started = hrtime(true);
        $totalCandidates = 0;

        foreach ($this->sampleListingIds as $listingId) {
            $result = $finder->forListing($listingId);
            $totalCandidates += count($result->candidateListingIds);
        }

        $elapsedMs = (hrtime(true) - $started) / 1_000_000;

        $this->assertGreaterThan(0, $totalCandidates);
        $this->assertLessThan(
            self::BUDGET_MS,
            $elapsedMs,
            sprintf('1,000 candidate lookups across 100k listings took %.2f ms (budget %.2f ms).', $elapsedMs, self::BUDGET_MS),
        );

        fwrite(STDOUT, sprintf("\n[FEAT-002 perf] 1,000 candidate lookups over 100,000 listings: %.2f ms (%d candidates found)\n", $elapsedMs, $totalCandidates));
    }
}

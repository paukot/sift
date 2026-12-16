<?php

namespace App\Modules\Analytics\Infrastructure\Persistence;

use App\Modules\Analytics\Application\Contracts\FactStore;
use App\Modules\Analytics\Domain\FactsVersion;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Builds one day of facts inside one transaction, in SQL, so the work stays in
 * the database whatever the number of listings.
 *
 * The rules (docs/08, sections 3 to 5):
 * - a listing exists on a day when it was first seen before the day ended, and
 *   is live when its last status change before that instant was not `removed`;
 * - its content is the newest snapshot valid before the day ended, never the
 *   current row, so history is not rewritten by later changes;
 * - a vacancy is the listings currently clustered together. Current membership
 *   is used on purpose: a merge or split corrects which postings were the same
 *   vacancy, and a rebuild applies the correction to past days;
 * - a vacancy takes its role, seniority, work mode and terms from one listing:
 *   a live one before a removed one, then the cluster's representative, then
 *   the earliest seen. Its salary comes from the first of those that states one.
 */
final class SqlFactStore implements FactStore
{
    private const LOCK = 'sift:analytics:facts';

    public function rebuildDay(string $date, DateTimeImmutable $start, DateTimeImmutable $end, DateTimeImmutable $builtAt): void
    {
        DB::transaction(function () use ($date, $start, $end, $builtAt): void {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [self::LOCK]);

            foreach (['analytics_days', 'daily_market_facts', 'daily_term_facts', 'daily_salary_facts', 'daily_source_health'] as $table) {
                DB::table($table)->where('date', $date)->delete();
            }

            $this->collectUnits($start->format(DATE_ATOM), $end->format(DATE_ATOM));
            $this->insertMarketFacts($date);
            $this->insertTermFacts($date);
            $this->insertSalaryFacts($date);
            $this->insertSourceHealth($date, $start->format(DATE_ATOM), $end->format(DATE_ATOM), $builtAt->format(DATE_ATOM));

            DB::table('analytics_days')->insert(['date' => $date, 'aggregation_version' => FactsVersion::CURRENT, 'built_at' => $builtAt->format(DATE_ATOM)]);
            DB::statement('DROP TABLE analytics_units');
        });
    }

    public function earliestListingSeenAt(): ?DateTimeImmutable
    {
        $earliest = DB::table('source_listings')->min('first_seen_at');

        return $earliest === null ? null : CarbonImmutable::parse((string) $earliest)->utc()->toDateTimeImmutable();
    }

    public function builtDays(string $from, string $to): array
    {
        $days = [];
        $rows = DB::table('analytics_days')
            ->where('aggregation_version', FactsVersion::CURRENT)
            ->whereBetween('date', [$from, $to])
            ->orderBy('date')
            ->get(['date', 'built_at']);

        foreach ($rows as $row) {
            $days[(string) $row->date] = CarbonImmutable::parse((string) $row->built_at)->utc()->toDateTimeImmutable();
        }

        return $days;
    }

    /**
     * One row per counted thing of the day, for both count bases, per source
     * and across all sources.
     */
    private function collectUnits(string $start, string $end): void
    {
        DB::statement(<<<'SQL'
            CREATE TEMPORARY TABLE analytics_units (
                count_basis text NOT NULL,
                source_code text NOT NULL,
                unit_id uuid NOT NULL,
                role_code text NOT NULL,
                seniority_code text NOT NULL,
                work_mode text NOT NULL,
                snapshot_id uuid,
                salary_snapshot_id uuid,
                source_set text,
                merge_kind text NOT NULL,
                is_active boolean NOT NULL,
                is_new boolean NOT NULL,
                is_removed boolean NOT NULL,
                is_reactivated boolean NOT NULL,
                has_warnings boolean NOT NULL
            ) ON COMMIT DROP
            SQL);

        DB::insert(<<<'SQL'
            INSERT INTO analytics_units
            WITH day AS (SELECT ?::timestamptz AS start_at, ?::timestamptz AS end_at),
            listings AS (
                SELECT l.id,
                    s.code AS source_code,
                    l.first_seen_at,
                    coalesce(m.cluster_id, l.id) AS vacancy_id,
                    coalesce(m.decision_type, 'exact') AS decision_type,
                    (c.representative_listing_id IS NOT DISTINCT FROM l.id) AS is_representative,
                    coalesce(at_end.to_status, 'active') <> 'removed' AS live_now,
                    coalesce(at_end.reason_code, '') = 'source_revoked' AS revoked,
                    (l.first_seen_at < day.start_at AND coalesce(at_start.to_status, 'active') <> 'removed') AS live_before,
                    l.first_seen_at < day.start_at AS existed_before,
                    content.id AS snapshot_id,
                    EXISTS (SELECT 1 FROM salary_ranges r WHERE r.snapshot_id = content.id AND r.is_explicit) AS has_salary
                FROM source_listings l
                CROSS JOIN day
                JOIN sources s ON s.id = l.source_id
                LEFT JOIN job_cluster_members m ON m.source_listing_id = l.id AND m.removed_at IS NULL
                LEFT JOIN job_clusters c ON c.id = m.cluster_id
                LEFT JOIN LATERAL (
                    SELECT e.to_status, e.reason_code FROM source_status_events e
                    WHERE e.source_listing_id = l.id AND e.occurred_at < day.end_at
                    ORDER BY e.occurred_at DESC, e.id DESC LIMIT 1
                ) at_end ON true
                LEFT JOIN LATERAL (
                    SELECT e.to_status FROM source_status_events e
                    WHERE e.source_listing_id = l.id AND e.occurred_at < day.start_at
                    ORDER BY e.occurred_at DESC, e.id DESC LIMIT 1
                ) at_start ON true
                LEFT JOIN LATERAL (
                    SELECT sn.id FROM listing_snapshots sn
                    WHERE sn.source_listing_id = l.id AND sn.valid_from < day.end_at
                    ORDER BY sn.snapshot_number DESC LIMIT 1
                ) content ON true
                WHERE l.first_seen_at < day.end_at
            ),
            units AS (
                SELECT scope.count_basis,
                    scope.source_code,
                    scope.unit_id,
                    bool_or(listings.existed_before) AS existed_before,
                    bool_or(listings.live_before) AS live_before,
                    bool_or(listings.live_now) AS live_now,
                    bool_or(listings.revoked) AS revoked,
                    min(listings.first_seen_at) AS first_seen_at,
                    (array_agg(listings.snapshot_id ORDER BY listings.live_now DESC, listings.is_representative DESC, listings.first_seen_at, listings.id))[1] AS snapshot_id,
                    (array_agg(listings.snapshot_id ORDER BY listings.live_now DESC, listings.is_representative DESC, listings.first_seen_at, listings.id)
                        FILTER (WHERE listings.has_salary AND listings.live_now))[1] AS salary_snapshot_id,
                    string_agg(DISTINCT listings.source_code, '+' ORDER BY listings.source_code) FILTER (WHERE listings.live_now) AS source_set,
                    CASE
                        WHEN count(*) FILTER (WHERE listings.live_now) <= 1 THEN 'single listing'
                        WHEN bool_or(listings.decision_type = 'manual') THEN 'merged by hand'
                        WHEN bool_or(listings.decision_type = 'suggested_confirmed') THEN 'merge confirmed'
                        ELSE 'merged automatically'
                    END AS merge_kind
                FROM listings
                CROSS JOIN LATERAL (VALUES
                    ('listing', listings.source_code, listings.id),
                    ('listing', 'all', listings.id),
                    ('vacancy', listings.source_code, listings.vacancy_id),
                    ('vacancy', 'all', listings.vacancy_id)
                ) AS scope(count_basis, source_code, unit_id)
                GROUP BY scope.count_basis, scope.source_code, scope.unit_id
            )
            SELECT units.count_basis,
                units.source_code,
                units.unit_id,
                coalesce(role.code, 'unknown'),
                coalesce(seniority.code, 'unknown'),
                coalesce(sn.work_mode, 'unknown'),
                units.snapshot_id,
                units.salary_snapshot_id,
                units.source_set,
                units.merge_kind,
                units.live_now,
                units.first_seen_at >= day.start_at,
                NOT units.live_now AND NOT units.revoked AND (units.live_before OR units.first_seen_at >= day.start_at),
                units.existed_before AND NOT units.live_before AND units.live_now,
                coalesce(jsonb_array_length(sn.warnings), 0) > 0
            FROM units
            CROSS JOIN day
            LEFT JOIN listing_snapshots sn ON sn.id = units.snapshot_id
            LEFT JOIN taxonomy_terms role ON role.id = sn.role_term_id
            LEFT JOIN taxonomy_terms seniority ON seniority.id = sn.seniority_term_id
            WHERE units.live_now OR units.live_before OR units.first_seen_at >= day.start_at
            SQL, [$start, $end]);
    }

    private function insertMarketFacts(string $date): void
    {
        DB::insert(<<<'SQL'
            INSERT INTO daily_market_facts (date, count_basis, source_code, role_code, seniority_code, work_mode, aggregation_version,
                active_count, new_count, removed_count, reactivated_count, salary_known_count, warning_count)
            SELECT ?::date, count_basis, source_code, role_code, seniority_code, work_mode, ?,
                count(*) FILTER (WHERE is_active),
                count(*) FILTER (WHERE is_new),
                count(*) FILTER (WHERE is_removed),
                count(*) FILTER (WHERE is_reactivated),
                count(*) FILTER (WHERE is_active AND salary_snapshot_id IS NOT NULL),
                count(*) FILTER (WHERE is_active AND has_warnings)
            FROM analytics_units
            GROUP BY count_basis, source_code, role_code, seniority_code, work_mode
            SQL, [$date, FactsVersion::CURRENT]);
    }

    /**
     * One (unit, dimension, term) is counted once, however often the listing
     * repeats it. A dimension a unit says nothing about counts as `unknown`.
     */
    private function insertTermFacts(string $date): void
    {
        DB::insert(<<<'SQL'
            INSERT INTO daily_term_facts (date, count_basis, source_code, role_code, seniority_code, work_mode, aggregation_version,
                dimension, term, active_count)
            WITH active AS (SELECT * FROM analytics_units WHERE is_active),
            skills AS (
                SELECT DISTINCT a.count_basis, a.source_code, a.unit_id, a.role_code, a.seniority_code, a.work_mode, t.code, st.requirement
                FROM active a
                JOIN snapshot_terms st ON st.snapshot_id = a.snapshot_id AND st.relation = 'skill' AND st.requirement <> 'excluded'
                JOIN taxonomy_terms t ON t.id = st.term_id
            ),
            places AS (
                SELECT a.count_basis, a.source_code, a.unit_id, a.role_code, a.seniority_code, a.work_mode,
                    location.value ->> 'city' AS city,
                    location.value ->> 'country' AS country,
                    coalesce((location.value ->> 'remote')::boolean, false) AS remote
                FROM active a
                LEFT JOIN listing_snapshots sn ON sn.id = a.snapshot_id
                LEFT JOIN LATERAL jsonb_array_elements(sn.locations) AS location(value) ON true
            ),
            values_of_units AS (
                SELECT count_basis, source_code, unit_id, role_code, seniority_code, work_mode, 'technology' AS dimension, code AS term FROM skills
                UNION
                SELECT count_basis, source_code, unit_id, role_code, seniority_code, work_mode, 'technology_required', code FROM skills WHERE requirement = 'required'
                UNION
                SELECT a.count_basis, a.source_code, a.unit_id, a.role_code, a.seniority_code, a.work_mode, 'technology_pair', a.code || ' + ' || b.code
                FROM skills a
                JOIN skills b ON b.count_basis = a.count_basis AND b.source_code = a.source_code AND b.unit_id = a.unit_id AND a.code < b.code
                UNION
                SELECT count_basis, source_code, unit_id, role_code, seniority_code, work_mode, 'location', coalesce(city, 'unknown') FROM places
                UNION
                SELECT count_basis, source_code, unit_id, role_code, seniority_code, work_mode, 'remote_scope',
                    CASE
                        WHEN bool_or(remote AND country <> 'PL') THEN 'cross-border'
                        WHEN bool_or(country = 'PL') THEN 'Poland only'
                        ELSE 'unknown'
                    END
                FROM places WHERE work_mode = 'remote'
                GROUP BY count_basis, source_code, unit_id, role_code, seniority_code, work_mode
                UNION
                SELECT a.count_basis, a.source_code, a.unit_id, a.role_code, a.seniority_code, a.work_mode, 'office_frequency', coalesce(sn.office_frequency, 'unknown')
                FROM active a
                JOIN listing_snapshots sn ON sn.id = a.snapshot_id
                WHERE a.work_mode IN ('hybrid', 'onsite')
                UNION
                SELECT a.count_basis, a.source_code, a.unit_id, a.role_code, a.seniority_code, a.work_mode, 'contract', coalesce(t.code, 'unknown')
                FROM active a
                LEFT JOIN snapshot_terms st ON st.snapshot_id = a.snapshot_id AND st.relation = 'contract'
                LEFT JOIN taxonomy_terms t ON t.id = st.term_id
                UNION
                SELECT count_basis, source_code, unit_id, role_code, seniority_code, work_mode, 'sources', source_set FROM active
                UNION
                SELECT count_basis, source_code, unit_id, role_code, seniority_code, work_mode, 'merge', merge_kind FROM active
            )
            SELECT ?::date, count_basis, source_code, role_code, seniority_code, work_mode, ?, dimension, left(term, 255), count(*)
            FROM values_of_units
            GROUP BY count_basis, source_code, role_code, seniority_code, work_mode, dimension, left(term, 255)
            SQL, [$date, FactsVersion::CURRENT]);
    }

    /**
     * Only salaries the source stated, never inferred ones, each kept in its own
     * contract, currency, period and tax basis.
     */
    private function insertSalaryFacts(string $date): void
    {
        DB::insert(<<<'SQL'
            INSERT INTO daily_salary_facts (date, count_basis, source_code, role_code, seniority_code, work_mode, aggregation_version,
                currency, period, tax_basis, contract, amount_min_minor, amount_max_minor, stated_count)
            WITH stated AS (
                SELECT a.count_basis, a.source_code, a.unit_id, a.role_code, a.seniority_code, a.work_mode,
                    r.currency, r.period, r.tax_basis, coalesce(t.code, 'unknown') AS contract,
                    min(r.amount_min_minor) AS amount_min_minor, max(r.amount_max_minor) AS amount_max_minor
                FROM analytics_units a
                JOIN salary_ranges r ON r.snapshot_id = a.salary_snapshot_id AND r.is_explicit
                LEFT JOIN taxonomy_terms t ON t.id = r.contract_term_id
                WHERE a.is_active
                GROUP BY a.count_basis, a.source_code, a.unit_id, a.role_code, a.seniority_code, a.work_mode, r.currency, r.period, r.tax_basis, coalesce(t.code, 'unknown')
            )
            SELECT ?::date, count_basis, source_code, role_code, seniority_code, work_mode, ?,
                currency, period, tax_basis, contract, amount_min_minor, amount_max_minor, count(*)
            FROM stated
            GROUP BY count_basis, source_code, role_code, seniority_code, work_mode, currency, period, tax_basis, contract, amount_min_minor, amount_max_minor
            SQL, [$date, FactsVersion::CURRENT]);
    }

    /**
     * A source that has ever run must have succeeded on the day, or the day is
     * a gap in what was observed. A day that is not over yet is only pending.
     */
    private function insertSourceHealth(string $date, string $start, string $end, string $builtAt): void
    {
        DB::insert(<<<'SQL'
            INSERT INTO daily_source_health (date, source_code, status, runs_total, runs_succeeded, quarantined_count, aggregation_version)
            WITH day AS (SELECT ?::timestamptz AS start_at, ?::timestamptz AS end_at, ?::timestamptz AS built_at)
            SELECT ?::date, s.code,
                CASE
                    WHEN count(r.id) FILTER (WHERE r.status = 'succeeded') = 0 AND day.end_at > day.built_at THEN 'pending'
                    WHEN count(r.id) FILTER (WHERE r.status = 'succeeded') = 0 THEN 'gap'
                    WHEN count(r.id) FILTER (WHERE r.status <> 'succeeded') > 0 THEN 'partial'
                    ELSE 'ok'
                END,
                count(r.id),
                count(r.id) FILTER (WHERE r.status = 'succeeded'),
                (SELECT count(*) FROM quarantined_records q WHERE q.source_id = s.id AND q.first_seen_at >= day.start_at AND q.first_seen_at < day.end_at),
                ?
            FROM sources s
            CROSS JOIN day
            LEFT JOIN ingestion_runs r ON r.source_id = s.id AND r.created_at >= day.start_at AND r.created_at < day.end_at
                AND r.status IN ('succeeded', 'failed', 'blocked', 'partial')
            WHERE EXISTS (SELECT 1 FROM ingestion_runs f WHERE f.source_id = s.id AND f.created_at < day.end_at)
            GROUP BY s.id, s.code, day.start_at, day.end_at, day.built_at
            SQL, [$start, $end, $builtAt, $date, FactsVersion::CURRENT]);
    }
}

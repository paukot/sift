<?php

namespace App\Modules\Analytics\Infrastructure\Persistence;

use App\Modules\Analytics\Application\Contracts\FunnelReader;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The funnel of one user's presets: what each active version observed, matched
 * and led to. A vacancy's evaluation is the latest one of each of its listings;
 * its stages come from the user's own workflow history.
 */
final class SqlFunnelReader implements FunnelReader
{
    /**
     * The latest evaluation of every listing under each active preset version of
     * the user, for vacancies first seen in the range. Binds: user, start, end.
     */
    private const MATCHED = <<<'SQL'
        matched AS (
            SELECT DISTINCT ON (p.id, e.source_listing_id)
                p.id AS preset_id,
                e.source_listing_id,
                m.cluster_id,
                c.first_seen_at,
                e.eligible,
                e.eligible AND e.score >= coalesce((v.configuration ->> 'notificationThreshold')::int, 75) AS above_alert,
                e.hard_failures
            FROM role_presets p
            JOIN role_preset_versions v ON v.id = p.active_version_id
            JOIN match_evaluations e ON e.preset_version_id = v.id
            JOIN job_cluster_members m ON m.source_listing_id = e.source_listing_id AND m.removed_at IS NULL
            JOIN job_clusters c ON c.id = m.cluster_id
            WHERE p.owner_user_id = ? AND c.first_seen_at >= ?::timestamptz AND c.first_seen_at < ?::timestamptz
            ORDER BY p.id, e.source_listing_id, e.evaluated_at DESC, e.id DESC
        )
        SQL;

    public function presets(string $userId, string $start, string $end): array
    {
        $matched = self::MATCHED;

        $rows = DB::select(<<<SQL
            WITH {$matched},
            vacancies AS (
                SELECT preset_id, cluster_id, min(first_seen_at) AS first_seen_at, count(*) AS listings,
                    bool_or(eligible) AS eligible, bool_or(above_alert) AS above_alert
                FROM matched GROUP BY preset_id, cluster_id
            ),
            history AS (
                SELECT cluster_id, min(occurred_at) AS first_action_at,
                    bool_or(new_status IN ('seen', 'saved', 'shortlisted', 'applied', 'interviewing', 'offer', 'rejected', 'withdrawn')) AS seen,
                    bool_or(new_status IN ('saved', 'shortlisted')) AS saved,
                    bool_or(new_status = 'applied') AS applied,
                    bool_or(new_status = 'interviewing') AS interviewing,
                    bool_or(new_status = 'offer') AS offered
                FROM user_job_state_events WHERE user_id = ? GROUP BY cluster_id
            )
            SELECT p.name AS preset,
                coalesce(sum(v.listings), 0) AS listings,
                count(v.cluster_id) AS vacancies,
                count(*) FILTER (WHERE v.eligible) AS eligible,
                count(*) FILTER (WHERE v.above_alert) AS above_alert,
                count(*) FILTER (WHERE h.seen) AS seen,
                count(*) FILTER (WHERE h.saved) AS saved,
                count(*) FILTER (WHERE h.applied) AS applied,
                count(*) FILTER (WHERE h.interviewing) AS interviewing,
                count(*) FILTER (WHERE h.offered) AS offers,
                count(*) FILTER (WHERE s.status = 'dismissed') AS dismissed,
                percentile_cont(0.5) WITHIN GROUP (ORDER BY extract(epoch FROM h.first_action_at - v.first_seen_at) / 3600) AS median_hours
            FROM role_presets p
            LEFT JOIN vacancies v ON v.preset_id = p.id
            LEFT JOIN history h ON h.cluster_id = v.cluster_id
            LEFT JOIN user_job_states s ON s.cluster_id = v.cluster_id AND s.user_id = p.owner_user_id
            WHERE p.owner_user_id = ? AND p.active_version_id IS NOT NULL
            GROUP BY p.id, p.name, p.priority
            ORDER BY p.priority, p.name
            SQL, [$userId, $start, $end, $userId, $userId]);

        return array_values(array_map(static fn (stdClass $row): array => [
            'preset' => (string) $row->preset,
            'listings' => (int) $row->listings,
            'vacancies' => (int) $row->vacancies,
            'eligible' => (int) $row->eligible,
            'above_alert' => (int) $row->above_alert,
            'seen' => (int) $row->seen,
            'saved' => (int) $row->saved,
            'applied' => (int) $row->applied,
            'interviewing' => (int) $row->interviewing,
            'offers' => (int) $row->offers,
            'dismissed' => (int) $row->dismissed,
            'median_hours_to_action' => $row->median_hours === null ? null : round((float) $row->median_hours, 1),
        ], $rows));
    }

    public function dismissalReasons(string $userId, string $start, string $end): array
    {
        $rows = DB::select(<<<'SQL'
            SELECT reason, count(*) AS vacancies
            FROM (
                SELECT DISTINCT ON (e.cluster_id) e.cluster_id, coalesce(nullif(trim(e.reason), ''), 'No reason given') AS reason
                FROM user_job_state_events e
                JOIN user_job_states s ON s.cluster_id = e.cluster_id AND s.user_id = e.user_id AND s.status = 'dismissed'
                JOIN job_clusters c ON c.id = e.cluster_id
                WHERE e.user_id = ? AND e.new_status = 'dismissed' AND c.first_seen_at >= ?::timestamptz AND c.first_seen_at < ?::timestamptz
                ORDER BY e.cluster_id, e.occurred_at DESC
            ) latest
            GROUP BY reason ORDER BY count(*) DESC, reason LIMIT 10
            SQL, [$userId, $start, $end]);

        return $this->counts($rows);
    }

    public function exclusionReasons(string $userId, string $start, string $end): array
    {
        $matched = self::MATCHED;

        $rows = DB::select(<<<SQL
            WITH {$matched}
            SELECT failure.value ->> 'code' AS reason, count(DISTINCT matched.cluster_id) AS vacancies
            FROM matched
            CROSS JOIN LATERAL jsonb_array_elements(matched.hard_failures) AS failure(value)
            WHERE NOT matched.eligible
            GROUP BY failure.value ->> 'code' ORDER BY count(DISTINCT matched.cluster_id) DESC, reason LIMIT 10
            SQL, [$userId, $start, $end]);

        return $this->counts($rows);
    }

    /**
     * @param  array<int, stdClass>  $rows
     * @return array<string, int>
     */
    private function counts(array $rows): array
    {
        $counts = [];

        foreach ($rows as $row) {
            $counts[(string) $row->reason] = (int) $row->vacancies;
        }

        return $counts;
    }
}

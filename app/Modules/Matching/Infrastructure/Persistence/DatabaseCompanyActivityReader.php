<?php

namespace App\Modules\Matching\Infrastructure\Persistence;

use App\Modules\Matching\Application\Contracts\CompanyActivityReader;
use App\Modules\Matching\Application\Data\CompanyApplication;
use App\Modules\Matching\Application\Data\CompanyVacancy;
use App\Modules\Matching\Application\Data\PostingHistory;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final class DatabaseCompanyActivityReader implements CompanyActivityReader
{
    private const COMPANY = 'e.match_name = (SELECT match_name FROM employers WHERE id = ?)';

    private const POSTED_AT = 'COALESCE(s.published_at, l.published_at, l.first_seen_at)';

    public function openVacancies(string $userId, string $employerId, string $exceptClusterId, int $limit): array
    {
        $rows = DB::select('
            SELECT c.id, s.title, s.locations, f.score, '.self::POSTED_AT.' AS posted_at, count(*) OVER () AS total
            FROM job_clusters c
            JOIN source_listings l ON l.id = c.representative_listing_id
            JOIN listing_snapshots s ON s.id = l.current_snapshot_id
            JOIN employers e ON e.id = s.employer_id
            LEFT JOIN cluster_feed_items f ON f.cluster_id = c.id AND f.user_id = ?
            WHERE '.self::COMPANY."
                AND c.status = 'active' AND c.merged_into_cluster_id IS NULL AND c.id <> ?
            ORDER BY f.score DESC NULLS LAST, posted_at DESC, c.id
            LIMIT ?", [$userId, $employerId, $exceptClusterId, $limit]);
        $rows = array_values(array_map(static fn (object $row): array => (array) $row, $rows));

        return [
            'total' => $rows === [] ? 0 : (int) $rows[0]['total'],
            'vacancies' => array_map(static fn (array $row): CompanyVacancy => new CompanyVacancy(
                (string) $row['id'],
                (string) $row['title'],
                self::cities((string) $row['locations']),
                new DateTimeImmutable((string) $row['posted_at']),
                $row['score'] === null ? null : (int) $row['score'],
            ), $rows),
        ];
    }

    public function postingHistory(string $employerId, string $normalizedTitle): PostingHistory
    {
        $row = (array) DB::selectOne('
            SELECT count(DISTINCT m.cluster_id) AS times_posted, min('.self::POSTED_AT.') AS first_posted_at
            FROM employers e
            JOIN listing_snapshots s ON s.employer_id = e.id
            JOIN source_listings l ON l.current_snapshot_id = s.id
            JOIN job_cluster_members m ON m.source_listing_id = l.id AND m.removed_at IS NULL
            WHERE '.self::COMPANY.' AND s.normalized_title = ?', [$employerId, $normalizedTitle]);

        return new PostingHistory(
            (int) $row['times_posted'],
            $row['first_posted_at'] === null ? null : new DateTimeImmutable((string) $row['first_posted_at']),
        );
    }

    public function applications(string $userId, string $employerId, string $exceptClusterId): array
    {
        $rows = DB::select('
            SELECT u.cluster_id, s.title, u.applied_at, u.status
            FROM user_job_states u
            JOIN job_clusters c ON c.id = u.cluster_id
            JOIN source_listings l ON l.id = c.representative_listing_id
            JOIN listing_snapshots s ON s.id = l.current_snapshot_id
            JOIN employers e ON e.id = s.employer_id
            WHERE u.user_id = ? AND u.applied_at IS NOT NULL AND u.cluster_id <> ? AND '.self::COMPANY.'
            ORDER BY u.applied_at DESC, u.cluster_id', [$userId, $exceptClusterId, $employerId]);

        return array_values(array_map(static function (object $row): CompanyApplication {
            $row = (array) $row;

            return new CompanyApplication((string) $row['cluster_id'], (string) $row['title'], new DateTimeImmutable((string) $row['applied_at']), (string) $row['status']);
        }, $rows));
    }

    /**
     * @return list<string>
     */
    private static function cities(string $locations): array
    {
        $cities = [];

        foreach ((array) json_decode($locations, true, flags: JSON_THROW_ON_ERROR) as $location) {
            if (is_array($location) && is_string($location['city'] ?? null)) {
                $cities[$location['city']] = true;
            }
        }

        return array_map(strval(...), array_keys($cities));
    }
}

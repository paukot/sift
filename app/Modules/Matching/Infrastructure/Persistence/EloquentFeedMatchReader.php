<?php

namespace App\Modules\Matching\Infrastructure\Persistence;

use App\Modules\Matching\Application\Contracts\FeedMatchReader;
use App\Modules\Matching\Application\Data\ClusterMatch;
use App\Modules\Matching\Domain\PresetMatch;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final class EloquentFeedMatchReader implements FeedMatchReader
{
    public function currentMatches(array $listingIds): array
    {
        if ($listingIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($listingIds), '?'));

        // The latest evaluation of each (snapshot, version) pair first, then the
        // eligibility filter: a newer ineligible verdict must hide an older eligible one.
        $rows = DB::select(<<<SQL
            SELECT e.id AS evaluation_id, e.source_listing_id, e.score, e.evaluated_at,
                   p.id AS preset_id, v.id AS preset_version_id, p.name AS preset_name,
                   p.priority AS preset_priority, p.owner_user_id
            FROM (
                SELECT DISTINCT ON (snapshot_id, preset_version_id) *
                FROM match_evaluations
                WHERE source_listing_id IN ({$placeholders})
                ORDER BY snapshot_id, preset_version_id, evaluated_at DESC, id ASC
            ) e
            JOIN role_preset_versions v ON v.id = e.preset_version_id
            JOIN role_presets p ON p.id = v.preset_id AND p.active_version_id = v.id AND p.enabled AND p.archived_at IS NULL
            JOIN users u ON u.id = p.owner_user_id AND u.deleted_at IS NULL
            JOIN source_listings l ON l.id = e.source_listing_id AND l.current_snapshot_id = e.snapshot_id
            WHERE e.eligible
            ORDER BY e.id
            SQL, $listingIds);

        return array_values(array_map(static function (object $row): ClusterMatch {
            $data = (array) $row;

            return new ClusterMatch(
                (string) $data['owner_user_id'],
                new PresetMatch(
                    evaluationId: (string) $data['evaluation_id'],
                    listingId: (string) $data['source_listing_id'],
                    presetId: (string) $data['preset_id'],
                    presetVersionId: (string) $data['preset_version_id'],
                    presetName: (string) $data['preset_name'],
                    presetPriority: (int) $data['preset_priority'],
                    score: (int) $data['score'],
                    evaluatedAt: new DateTimeImmutable((string) $data['evaluated_at']),
                ),
            );
        }, $rows));
    }
}

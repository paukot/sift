<?php

namespace App\Modules\Matching\Infrastructure\Persistence;

use App\Modules\Matching\Application\Contracts\EvaluationReader;
use App\Modules\Matching\Application\Data\StoredEvaluation;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final class EloquentEvaluationReader implements EvaluationReader
{
    public function currentForListings(array $listingIds): array
    {
        if ($listingIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($listingIds), '?'));

        $rows = DB::select(<<<SQL
            SELECT DISTINCT ON (e.source_listing_id, e.preset_version_id)
                e.id, e.source_listing_id, e.snapshot_id, e.preset_version_id, e.evaluated_at, e.eligible, e.score,
                e.component_scores, e.evidence, e.matcher_version, e.ranking_version, e.dictionary_version
            FROM match_evaluations e
            JOIN source_listings l ON l.id = e.source_listing_id AND l.current_snapshot_id = e.snapshot_id
            WHERE e.source_listing_id IN ({$placeholders})
            ORDER BY e.source_listing_id, e.preset_version_id, e.evaluated_at DESC, e.id DESC
            SQL, $listingIds);

        return array_values(array_map(static function (object $row): StoredEvaluation {
            $data = (array) $row;
            $evidence = json_decode((string) $data['evidence'], true, 32, JSON_THROW_ON_ERROR);
            $components = json_decode((string) $data['component_scores'], true, 32, JSON_THROW_ON_ERROR);

            return new StoredEvaluation(
                id: (string) $data['id'],
                listingId: (string) $data['source_listing_id'],
                snapshotId: (string) $data['snapshot_id'],
                presetVersionId: (string) $data['preset_version_id'],
                evaluatedAt: new DateTimeImmutable((string) $data['evaluated_at']),
                eligible: (bool) $data['eligible'],
                score: (int) $data['score'],
                components: is_array($components) ? array_values($components) : [],
                adjustments: is_array($evidence) && is_array($evidence['adjustments'] ?? null) ? array_values($evidence['adjustments']) : [],
                reasons: is_array($evidence) && is_array($evidence['reasons'] ?? null) ? array_values($evidence['reasons']) : [],
                matcherVersion: (string) $data['matcher_version'],
                rankingVersion: (string) $data['ranking_version'],
                dictionaryVersion: (string) $data['dictionary_version'],
            );
        }, $rows));
    }
}

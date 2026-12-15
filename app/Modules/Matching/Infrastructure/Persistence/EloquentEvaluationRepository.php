<?php

namespace App\Modules\Matching\Infrastructure\Persistence;

use App\Modules\Matching\Application\Contracts\EvaluationRepository;
use App\Modules\Matching\Application\Data\NewEvaluation;
use App\Modules\Matching\Domain\Reason;
use App\Modules\Matching\Infrastructure\Models\MatchEvaluationRecord;
use Illuminate\Support\Facades\DB;

final class EloquentEvaluationRepository implements EvaluationRepository
{
    public function exists(string $inputHash): bool
    {
        return MatchEvaluationRecord::query()->where('input_hash', $inputHash)->exists();
    }

    public function insertIfAbsent(NewEvaluation $evaluation): bool
    {
        $result = $evaluation->result;

        $written = DB::table('match_evaluations')->insertOrIgnore([
            'id' => $evaluation->id,
            'source_listing_id' => $evaluation->sourceListingId,
            'snapshot_id' => $evaluation->snapshotId,
            'cluster_id' => $evaluation->clusterId,
            'preset_version_id' => $evaluation->presetVersionId,
            'evaluated_at' => $evaluation->evaluatedAt->format('Y-m-d H:i:sP'),
            'eligible' => $result->eligible,
            'score' => $result->score,
            'hard_failures' => $this->json(array_map(static fn (Reason $reason): array => $reason->toArray(), $result->hardFailures())),
            'component_scores' => $this->json($result->toArray()['components']),
            'evidence' => $this->json([
                'adjustments' => $result->toArray()['adjustments'],
                'reasons' => $result->toArray()['reasons'],
            ]),
            'matcher_version' => $result->matcherVersion,
            'ranking_version' => $result->rankingVersion,
            'dictionary_version' => $evaluation->dictionaryVersion,
            'input_hash' => $evaluation->inputHash,
            'created_at' => $evaluation->createdAt->format('Y-m-d H:i:sP'),
        ]);

        return $written > 0;
    }

    public function assignCluster(string $listingId, string $clusterId): int
    {
        return MatchEvaluationRecord::query()
            ->where('source_listing_id', $listingId)
            ->where(static function ($query) use ($clusterId): void {
                $query->whereNull('cluster_id')->orWhere('cluster_id', '!=', $clusterId);
            })
            ->update(['cluster_id' => $clusterId]);
    }

    /**
     * @param  array<array-key, mixed>  $value
     */
    private function json(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}

<?php

namespace App\Modules\Matching\Infrastructure\Persistence;

use App\Modules\Matching\Application\Contracts\FeedReader;
use App\Modules\Matching\Application\Data\FeedCriteria;
use App\Modules\Matching\Application\Data\FeedItem;
use App\Modules\Matching\Domain\FeedCursor;
use App\Modules\Matching\Infrastructure\Models\ClusterFeedItemRecord;
use Illuminate\Database\Eloquent\Builder;

final class EloquentFeedReader implements FeedReader
{
    public function after(string $userId, FeedCriteria $criteria, ?FeedCursor $cursor, int $limit): array
    {
        $query = ClusterFeedItemRecord::query()->where('user_id', $userId);

        $this->filter($query, $criteria);

        if ($cursor !== null) {
            $this->startAfter($query, $cursor);
        }

        $records = $query
            ->orderByDesc('score')
            ->orderByRaw('published_at DESC NULLS LAST')
            ->orderByDesc('first_seen_at')
            ->orderBy('cluster_id')
            ->limit($limit)
            ->get();

        return array_values($records->map(fn (ClusterFeedItemRecord $record): FeedItem => $this->item($record))->all());
    }

    public function find(string $userId, string $clusterId): ?FeedItem
    {
        $record = ClusterFeedItemRecord::query()->where('user_id', $userId)->where('cluster_id', $clusterId)->first();

        return $record === null ? null : $this->item($record);
    }

    public function workflowStatusesInUse(string $userId): array
    {
        return array_values(ClusterFeedItemRecord::query()
            ->where('user_id', $userId)
            ->distinct()
            ->orderBy('workflow_status')
            ->pluck('workflow_status')
            ->map(static fn (mixed $status): string => (string) $status)
            ->all());
    }

    public function matchCountsByPreset(string $userId): array
    {
        $counts = [];

        foreach (ClusterFeedItemRecord::query()
            ->where('user_id', $userId)
            ->where('cluster_status', 'active')
            ->groupBy('preset_id')
            ->selectRaw('preset_id, count(*) as matches')
            ->get() as $row) {
            $counts[(string) $row->getAttribute('preset_id')] = (int) $row->getAttribute('matches');
        }

        return $counts;
    }

    /**
     * @param  Builder<ClusterFeedItemRecord>  $query
     */
    private function filter(Builder $query, FeedCriteria $criteria): void
    {
        if (! $criteria->includeClosed) {
            $query->where('cluster_status', 'active');
        }

        if ($criteria->excludedEmployerIds !== []) {
            // A vacancy without an employer is never excluded, and NOT IN alone would drop it.
            $query->where(static function (Builder $allowed) use ($criteria): void {
                $allowed->whereNull('employer_id')->orWhereNotIn('employer_id', $criteria->excludedEmployerIds);
            });
        }

        if ($criteria->presetId !== null) {
            $query->where('preset_id', $criteria->presetId);
        }

        if ($criteria->minScore !== null) {
            $query->where('score', '>=', $criteria->minScore);
        }

        if ($criteria->workflowStatuses !== []) {
            $query->whereIn('workflow_status', $criteria->workflowStatuses);
        }

        if ($criteria->excludedWorkflowStatuses !== []) {
            $query->whereNotIn('workflow_status', $criteria->excludedWorkflowStatuses);
        }

        if ($criteria->sourceCode !== null) {
            $query->whereRaw('source_codes @> ?::jsonb', [json_encode([$criteria->sourceCode], JSON_THROW_ON_ERROR)]);
        }

        if ($criteria->workModes !== []) {
            $query->whereIn('work_mode', $criteria->workModes);
        }

        if ($criteria->seniorityCodes !== []) {
            $query->whereIn('seniority_code', $criteria->seniorityCodes);
        }

        if ($criteria->hasSalary !== null) {
            $query->where('has_salary', $criteria->hasSalary);
        }

        foreach ($this->words($criteria->text) as $word) {
            $pattern = '%'.addcslashes($word, '\\%_').'%';

            $query->where(static function (Builder $inner) use ($pattern): void {
                $inner->where('title', 'ILIKE', $pattern)->orWhere('employer_name', 'ILIKE', $pattern);
            });
        }
    }

    /**
     * Every row that orders strictly after the cursor: a lower score, or the
     * same score and a later place by publication time (a missing time is
     * last), first-seen time (newer first) and cluster id.
     *
     * @param  Builder<ClusterFeedItemRecord>  $query
     */
    private function startAfter(Builder $query, FeedCursor $cursor): void
    {
        $published = $cursor->publishedAt?->format('Y-m-d H:i:sP');
        $firstSeen = $cursor->firstSeenAt->format('Y-m-d H:i:sP');

        $query->where(static function (Builder $after) use ($cursor, $published, $firstSeen): void {
            $after->where('score', '<', $cursor->score)
                ->orWhere(static function (Builder $sameScore) use ($cursor, $published, $firstSeen): void {
                    $sameScore->where('score', $cursor->score)
                        ->where(static function (Builder $later) use ($cursor, $published, $firstSeen): void {
                            $tail = static function (Builder $same) use ($cursor, $firstSeen): void {
                                $same->where('first_seen_at', '<', $firstSeen)
                                    ->orWhere(static function (Builder $tie) use ($cursor, $firstSeen): void {
                                        $tie->where('first_seen_at', $firstSeen)->where('cluster_id', '>', $cursor->clusterId);
                                    });
                            };

                            if ($published === null) {
                                $later->whereNull('published_at')->where($tail);

                                return;
                            }

                            $later->where('published_at', '<', $published)
                                ->orWhereNull('published_at')
                                ->orWhere(static function (Builder $samePublished) use ($published, $tail): void {
                                    $samePublished->where('published_at', $published)->where($tail);
                                });
                        });
                });
        });
    }

    /**
     * @return list<string>
     */
    private function words(?string $text): array
    {
        if ($text === null) {
            return [];
        }

        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);

        return $words === false ? [] : $words;
    }

    private function item(ClusterFeedItemRecord $record): FeedItem
    {
        return new FeedItem(
            clusterId: $record->cluster_id,
            representativeListingId: $record->representative_listing_id,
            representativeSnapshotId: $record->representative_snapshot_id,
            bestEvaluationId: $record->best_evaluation_id,
            presetId: $record->preset_id,
            presetName: $record->preset_name,
            score: $record->score,
            publishedAt: $record->published_at?->toDateTimeImmutable(),
            firstSeenAt: $record->first_seen_at->toDateTimeImmutable(),
            materialChangeAt: $record->material_change_at?->toDateTimeImmutable(),
            clusterActive: $record->cluster_status === 'active',
            workflowStatus: $record->workflow_status,
            sourceCount: $record->source_count,
            sourceCodes: $record->source_codes,
            title: $record->title,
            employerName: $record->employer_name,
            roleCode: $record->role_code,
            seniorityCode: $record->seniority_code,
            workMode: $record->work_mode,
            hasSalary: $record->has_salary,
            salaryMaxMinor: $record->salary_max_minor,
            salaryCurrency: $record->salary_currency,
            salaryPeriod: $record->salary_period,
            technologies: $record->technologies,
            employerId: $record->employer_id,
        );
    }
}

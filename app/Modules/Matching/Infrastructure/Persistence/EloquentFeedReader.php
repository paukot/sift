<?php

namespace App\Modules\Matching\Infrastructure\Persistence;

use App\Modules\Matching\Application\Contracts\FeedReader;
use App\Modules\Matching\Application\Data\FeedCriteria;
use App\Modules\Matching\Application\Data\FeedItem;
use App\Modules\Matching\Application\Data\FeedSort;
use App\Modules\Matching\Domain\FeedCursor;
use App\Modules\Matching\Domain\ReasonCode;
use App\Modules\Matching\Infrastructure\Models\ClusterFeedItemRecord;
use App\Shared\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

final readonly class EloquentFeedReader implements FeedReader
{
    private const FAMILY_ORDER = [
        'score' => 'score DESC, published_at DESC NULLS LAST, first_seen_at DESC, cluster_id',
        'newest' => 'published_at DESC NULLS LAST, first_seen_at DESC, cluster_id',
    ];

    public function __construct(private Clock $clock) {}

    public function after(string $userId, FeedCriteria $criteria, ?FeedCursor $cursor, int $limit): array
    {
        $query = ClusterFeedItemRecord::query()->where('user_id', $userId);

        $this->filter($query, $criteria);

        if ($criteria->grouped) {
            $query = $this->bestOfEachFamily($query, $criteria->sort);
        }

        if ($cursor !== null) {
            if ($criteria->sort === FeedSort::Newest) {
                $this->startAfterNewest($query, $cursor);
            } else {
                $this->startAfter($query, $cursor);
            }
        }

        if ($criteria->sort === FeedSort::Score) {
            $query->orderByDesc('score');
        }

        $records = $query
            ->orderByRaw('published_at DESC NULLS LAST')
            ->orderByDesc('first_seen_at')
            ->orderBy('cluster_id')
            ->limit($limit)
            ->get();

        return array_values($records->map(fn (ClusterFeedItemRecord $record): FeedItem => $this->item($record))->all());
    }

    public function count(string $userId, FeedCriteria $criteria): int
    {
        $query = ClusterFeedItemRecord::query()->where('user_id', $userId);

        $this->filter($query, $criteria);

        return $criteria->grouped ? $query->distinct()->count('family_key') : $query->count();
    }

    public function postings(string $userId, FeedCriteria $criteria, array $familyKeys): array
    {
        if ($familyKeys === []) {
            return [];
        }

        $query = ClusterFeedItemRecord::query()->where('user_id', $userId)->whereIn('family_key', $familyKeys);

        $this->filter($query, $criteria);

        $postings = [];

        foreach ($query->orderByRaw(self::FAMILY_ORDER[$criteria->sort->value])->get() as $record) {
            $postings[$record->family_key][] = $this->item($record);
        }

        return $postings;
    }

    public function familyKeysByCluster(string $userId, array $familyKeys): array
    {
        if ($familyKeys === []) {
            return [];
        }

        $keys = [];

        foreach (ClusterFeedItemRecord::query()
            ->where('user_id', $userId)
            ->whereIn('family_key', $familyKeys)
            ->orderBy('cluster_id')
            ->get(['cluster_id', 'family_key']) as $record) {
            $keys[$record->cluster_id] = $record->family_key;
        }

        return $keys;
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

    public function titled(string $userId, string $title): array
    {
        $records = ClusterFeedItemRecord::query()
            ->where('user_id', $userId)
            ->whereRaw("lower(regexp_replace(btrim(title), '\s+', ' ', 'g')) = ?", [mb_strtolower($title)])
            ->orderByDesc('first_seen_at')
            ->orderBy('cluster_id')
            ->limit(20)
            ->get();

        return array_values($records->map(fn (ClusterFeedItemRecord $record): FeedItem => $this->item($record))->all());
    }

    public function topValues(string $userId, string $column, int $limit): array
    {
        $column = match ($column) {
            'technologies' => 'technologies',
            'cities' => 'cities',
            'contract_types' => 'contract_types',
        };

        $rows = DB::select(
            "SELECT facet.value
             FROM cluster_feed_items, jsonb_array_elements_text({$column}) AS facet(value)
             WHERE user_id = ? AND cluster_status = 'active'
             GROUP BY facet.value
             ORDER BY count(*) DESC, facet.value
             LIMIT ?",
            [$userId, $limit],
        );

        return array_values(array_map(static fn (object $row): string => (string) ((array) $row)['value'], $rows));
    }

    public function employerName(string $userId, string $employerId): ?string
    {
        $name = ClusterFeedItemRecord::query()->where('user_id', $userId)->where('employer_id', $employerId)->value('employer_name');

        return is_string($name) ? $name : null;
    }

    public function matchCountsByPreset(string $userId): array
    {
        $counts = [];

        foreach (ClusterFeedItemRecord::query()
            ->where('user_id', $userId)
            ->where('cluster_status', 'active')
            ->where($this->stillOpen(...))
            ->groupBy('preset_id')
            ->selectRaw('preset_id, count(*) as matches')
            ->get() as $row) {
            $counts[(string) $row->getAttribute('preset_id')] = (int) $row->getAttribute('matches');
        }

        return $counts;
    }

    public function missingSkills(string $userId, FeedCriteria $criteria): array
    {
        $query = ClusterFeedItemRecord::query()->where('user_id', $userId);
        $this->filter($query, $criteria);

        if ($criteria->grouped) {
            $query = $this->bestOfEachFamily($query, $criteria->sort);
        }

        $skills = [];

        foreach ((clone $query)
            ->join('match_evaluations', 'match_evaluations.id', '=', 'cluster_feed_items.best_evaluation_id')
            ->crossJoin(new Expression("LATERAL jsonb_array_elements(match_evaluations.evidence -> 'reasons') AS reason"))
            ->crossJoin(new Expression("LATERAL jsonb_array_elements_text(reason -> 'evidence' -> 'uncovered') AS skill"))
            ->whereRaw("reason ->> 'code' = ?", [ReasonCode::StackFit->value])
            ->groupBy('cluster_feed_items.preset_id')
            ->groupByRaw('skill')
            ->orderByRaw('count(*) DESC, skill')
            ->selectRaw('cluster_feed_items.preset_id, skill, count(*) AS jobs')
            ->get() as $row) {
            $skills[(string) $row->getAttribute('preset_id')][] = ['code' => (string) $row->getAttribute('skill'), 'jobs' => (int) $row->getAttribute('jobs')];
        }

        $presets = [];

        foreach ($query
            ->groupBy('preset_id', 'preset_name')
            ->orderByRaw('count(*) DESC, preset_name, preset_id')
            ->selectRaw('preset_id, preset_name, count(*) AS jobs')
            ->get() as $row) {
            $presetId = (string) $row->getAttribute('preset_id');
            $presets[] = [
                'presetId' => $presetId,
                'presetName' => (string) $row->getAttribute('preset_name'),
                'jobs' => (int) $row->getAttribute('jobs'),
                'skills' => $skills[$presetId] ?? [],
            ];
        }

        return $presets;
    }

    /**
     * The filtered rows cut down to the best of each family, which also carries
     * the family's size. The best is chosen after the filters, so a filter never
     * hides a posting behind a better one it leaves out.
     *
     * @param  Builder<ClusterFeedItemRecord>  $filtered
     * @return Builder<ClusterFeedItemRecord>
     */
    private function bestOfEachFamily(Builder $filtered, FeedSort $sort): Builder
    {
        $filtered
            ->select('*')
            ->selectRaw(
                "row_number() OVER (PARTITION BY family_key ORDER BY (cluster_status = 'active' AND (open_until IS NULL OR open_until > ?)) DESC, ".self::FAMILY_ORDER[$sort->value].') AS family_rank',
                [$this->now()],
            )
            ->selectRaw('count(*) OVER (PARTITION BY family_key) AS family_size');

        return ClusterFeedItemRecord::query()->fromSub($filtered, 'cluster_feed_items')->where('family_rank', 1);
    }

    /**
     * @param  Builder<ClusterFeedItemRecord>  $query
     */
    private function stillOpen(Builder $query): void
    {
        $query->whereNull('open_until')->orWhere('open_until', '>', $this->now());
    }

    private function now(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:sP');
    }

    /**
     * @param  Builder<ClusterFeedItemRecord>  $query
     */
    private function filter(Builder $query, FeedCriteria $criteria): void
    {
        if (! $criteria->includeClosed) {
            $query->where('cluster_status', 'active');
        }

        if (! $criteria->includeExpired) {
            $query->where($this->stillOpen(...));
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

        $this->whereListsAny($query, 'work_modes', $criteria->workModes);
        $this->whereListsAny($query, 'seniority_codes', $criteria->seniorityCodes);

        if ($criteria->hasSalary !== null) {
            $query->where('has_salary', $criteria->hasSalary);
        }

        if ($criteria->employerId !== null) {
            $query->where('employer_id', $criteria->employerId);
        }

        if ($criteria->technologies !== []) {
            $query->whereRaw('technologies @> ?::jsonb', [json_encode($criteria->technologies, JSON_THROW_ON_ERROR)]);
        }

        $this->whereListsAny($query, 'cities', $criteria->cities);
        $this->whereListsAny($query, 'contract_types', $criteria->contractTypes);

        if ($criteria->onlyNew) {
            $this->whereSince($query, 'first_seen_at', $criteria->since);
        }

        if ($criteria->onlyChanged) {
            $this->whereSince($query, 'material_change_at', $criteria->since);
        }

        foreach ($this->words($criteria->text) as $word) {
            $pattern = '%'.addcslashes($word, '\\%_').'%';

            $query->where(static function (Builder $inner) use ($pattern): void {
                $inner->where('title', 'ILIKE', $pattern)->orWhere('employer_name', 'ILIKE', $pattern);
            });
        }
    }

    /**
     * Rows whose list holds at least one of the values. Written as one
     * containment per value so the GIN index serves it.
     *
     * @param  Builder<ClusterFeedItemRecord>  $query
     * @param  'cities'|'contract_types'|'work_modes'|'seniority_codes'  $column
     * @param  list<string>  $values
     */
    private function whereListsAny(Builder $query, string $column, array $values): void
    {
        if ($values === []) {
            return;
        }

        $query->where(static function (Builder $any) use ($column, $values): void {
            foreach ($values as $value) {
                $any->orWhereRaw($column.' @> ?::jsonb', [json_encode([$value], JSON_THROW_ON_ERROR)]);
            }
        });
    }

    /**
     * @param  Builder<ClusterFeedItemRecord>  $query
     */
    private function whereSince(Builder $query, string $column, ?DateTimeImmutable $since): void
    {
        if ($since === null) {
            $query->whereRaw('false');

            return;
        }

        $query->where($column, '>', $since->format('Y-m-d H:i:sP'));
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
        $query->where(function (Builder $after) use ($cursor): void {
            $after->where('score', '<', $cursor->score)
                ->orWhere(function (Builder $sameScore) use ($cursor): void {
                    $sameScore->where('score', $cursor->score)->where(fn (Builder $later) => $this->afterPublication($later, $cursor));
                });
        });
    }

    /**
     * The same position when the feed is ordered by publication alone: the score takes no part.
     *
     * @param  Builder<ClusterFeedItemRecord>  $query
     */
    private function startAfterNewest(Builder $query, FeedCursor $cursor): void
    {
        $query->where(fn (Builder $later) => $this->afterPublication($later, $cursor));
    }

    /**
     * Rows that come after the cursor by publication time (the newest first, the unpublished last), then first seen, then cluster id.
     *
     * @param  Builder<ClusterFeedItemRecord>  $later
     */
    private function afterPublication(Builder $later, FeedCursor $cursor): void
    {
        $published = $cursor->publishedAt?->format('Y-m-d H:i:sP');
        $firstSeen = $cursor->firstSeenAt->format('Y-m-d H:i:sP');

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
            seniorityCodes: $record->seniority_codes ?? [],
            workModes: $record->work_modes ?? [],
            cities: $record->cities ?? [],
            openUntil: $record->open_until?->toDateTimeImmutable(),
            familyKey: $record->family_key,
            postings: (int) ($record->getAttribute('family_size') ?? 1),
        );
    }
}

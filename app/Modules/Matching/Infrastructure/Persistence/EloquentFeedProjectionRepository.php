<?php

namespace App\Modules\Matching\Infrastructure\Persistence;

use App\Modules\Matching\Application\Contracts\FeedProjectionRepository;
use App\Modules\Matching\Application\Data\NewFeedItem;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

final class EloquentFeedProjectionRepository implements FeedProjectionRepository
{
    /**
     * Every column a rebuild may change. `id`, the user and cluster that
     * identify the row, and workflow_status are deliberately absent: the status
     * is only the starting value of a new row.
     */
    private const UPDATED_COLUMNS = [
        'representative_listing_id', 'representative_snapshot_id', 'best_evaluation_id', 'preset_id',
        'preset_version_id', 'preset_name', 'score', 'published_at', 'first_seen_at', 'material_change_at',
        'cluster_status', 'source_count', 'source_codes', 'title', 'employer_name', 'role_code',
        'seniority_code', 'work_mode', 'has_salary', 'salary_max_minor', 'salary_currency', 'salary_period',
        'technologies', 'projection_version', 'projected_at', 'employer_id', 'cities', 'contract_types', 'seniority_codes', 'work_modes',
        'family_key', 'open_until',
    ];

    public function upsert(array $items): void
    {
        if ($items === []) {
            return;
        }

        DB::table('cluster_feed_items')->upsert(
            array_map(fn (NewFeedItem $item): array => $this->row($item), $items),
            ['user_id', 'cluster_id'],
            self::UPDATED_COLUMNS,
        );
    }

    public function deleteForClusterExcept(string $clusterId, array $keepUserIds): int
    {
        return DB::table('cluster_feed_items')
            ->where('cluster_id', $clusterId)
            ->when($keepUserIds !== [], static fn ($query) => $query->whereNotIn('user_id', $keepUserIds))
            ->delete();
    }

    public function clusterIdsOfPreset(string $presetId): array
    {
        $rows = DB::select(<<<'SQL'
            SELECT cluster_id FROM (
                SELECT e.cluster_id
                FROM match_evaluations e
                JOIN role_preset_versions v ON v.id = e.preset_version_id
                WHERE v.preset_id = ? AND e.cluster_id IS NOT NULL
                UNION
                SELECT cluster_id FROM cluster_feed_items WHERE preset_id = ?
            ) clusters
            ORDER BY cluster_id
            SQL, [$presetId, $presetId]);

        return array_values(array_map(static fn (object $row): string => (string) ((array) $row)['cluster_id'], $rows));
    }

    public function clusterIdsExpiredBy(DateTimeImmutable $moment): array
    {
        return array_values(DB::table('cluster_feed_items')
            ->where('cluster_status', 'active')
            ->where('open_until', '<=', $this->time($moment))
            ->distinct()
            ->orderBy('cluster_id')
            ->pluck('cluster_id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function row(NewFeedItem $item): array
    {
        return [
            'id' => $item->id,
            'user_id' => $item->userId,
            'cluster_id' => $item->clusterId,
            'representative_listing_id' => $item->representativeListingId,
            'representative_snapshot_id' => $item->representativeSnapshotId,
            'best_evaluation_id' => $item->bestEvaluationId,
            'preset_id' => $item->presetId,
            'preset_version_id' => $item->presetVersionId,
            'preset_name' => $item->presetName,
            'score' => $item->score,
            'published_at' => $this->time($item->publishedAt),
            'first_seen_at' => $this->time($item->firstSeenAt),
            'material_change_at' => $this->time($item->materialChangeAt),
            'cluster_status' => $item->clusterStatus->value,
            'workflow_status' => $item->workflowStatus,
            'source_count' => $item->sourceCount,
            'source_codes' => json_encode($item->sourceCodes, JSON_THROW_ON_ERROR),
            'title' => $item->title,
            'employer_name' => $item->employerName,
            'employer_id' => $item->employerId,
            'role_code' => $item->roleCode,
            'seniority_code' => $item->seniorityCode,
            'work_mode' => $item->workMode,
            'has_salary' => $item->hasSalary,
            'salary_max_minor' => $item->salaryMaxMinor,
            'salary_currency' => $item->salaryCurrency,
            'salary_period' => $item->salaryPeriod,
            'technologies' => json_encode($item->technologies, JSON_THROW_ON_ERROR),
            'cities' => json_encode($item->cities, JSON_THROW_ON_ERROR),
            'contract_types' => json_encode($item->contractTypes, JSON_THROW_ON_ERROR),
            'seniority_codes' => json_encode($item->seniorityCodes, JSON_THROW_ON_ERROR),
            'work_modes' => json_encode($item->workModes, JSON_THROW_ON_ERROR),
            'family_key' => $item->familyKey,
            'open_until' => $this->time($item->openUntil),
            'projection_version' => $item->projectionVersion,
            'projected_at' => $this->time($item->projectedAt),
        ];
    }

    private function time(?DateTimeImmutable $time): ?string
    {
        return $time?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:sP');
    }
}

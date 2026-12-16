<?php

namespace App\Modules\Deduplication\Infrastructure\Persistence;

use App\Modules\Deduplication\Application\Contracts\ClusterRepository;
use App\Modules\Deduplication\Application\Data\ClusterAssignment;
use App\Modules\Deduplication\Application\Data\ClusterMemberSummary;
use App\Modules\Deduplication\Application\Data\ClusterSummary;
use App\Modules\Deduplication\Application\Data\NewCluster;
use App\Modules\Deduplication\Domain\ClusterStatus;
use App\Modules\Deduplication\Domain\DecisionType;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterMemberRecord;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EloquentClusterRepository implements ClusterRepository
{
    public function clusterIdOfListing(string $listingId): ?string
    {
        $clusterId = JobClusterMemberRecord::query()
            ->where('source_listing_id', $listingId)
            ->whereNull('removed_at')
            ->value('cluster_id');

        return $clusterId === null ? null : (string) $clusterId;
    }

    public function lineageClusterIds(string $clusterId): array
    {
        $rows = DB::select(
            <<<'SQL'
            WITH RECURSIVE lineage AS (
                SELECT id, 0 AS depth
                FROM job_clusters
                WHERE id = ?
                UNION ALL
                SELECT c.id, l.depth + 1
                FROM job_clusters c
                JOIN lineage l ON c.merged_into_cluster_id = l.id
                WHERE l.depth < 32
            )
            SELECT id FROM lineage ORDER BY depth, id
            SQL,
            [$clusterId],
        );

        $ids = [];

        foreach ($rows as $row) {
            $ids[] = (string) $row->id;
        }

        return $ids;
    }

    public function createForListing(NewCluster $cluster): ClusterAssignment
    {
        return DB::transaction(function () use ($cluster): ClusterAssignment {
            // The listing row is the lock: concurrent assignments of one listing queue up here.
            DB::table('source_listings')->where('id', $cluster->listingId)->lockForUpdate()->value('id');

            $existing = $this->clusterIdOfListing($cluster->listingId);

            if ($existing !== null) {
                return new ClusterAssignment($existing, false);
            }

            $at = $cluster->at->format('Y-m-d H:i:sP');

            DB::table('job_clusters')->insert([
                'id' => $cluster->clusterId,
                'representative_listing_id' => $cluster->listingId,
                'status' => $cluster->status->value,
                'first_seen_at' => $cluster->firstSeenAt->format('Y-m-d H:i:sP'),
                'last_active_at' => $cluster->lastActiveAt->format('Y-m-d H:i:sP'),
                'created_at' => $at,
                'updated_at' => $at,
            ]);

            DB::table('job_cluster_members')->insert([
                'id' => (string) Str::uuid7(),
                'cluster_id' => $cluster->clusterId,
                'source_listing_id' => $cluster->listingId,
                'decision_type' => $cluster->decisionType->value,
                'rule_version' => $cluster->ruleVersion,
                'similarity_score' => null,
                'evidence' => json_encode($cluster->evidence, JSON_THROW_ON_ERROR),
                'added_at' => $at,
            ]);

            return new ClusterAssignment($cluster->clusterId, true);
        });
    }

    public function find(string $clusterId): ?ClusterSummary
    {
        $record = JobClusterRecord::query()->find($clusterId);

        return $record === null ? null : $this->summary($record);
    }

    public function lock(string $clusterId): ?ClusterSummary
    {
        $record = JobClusterRecord::query()->whereKey($clusterId)->lockForUpdate()->first();

        return $record === null ? null : $this->summary($record);
    }

    public function lockMany(array $clusterIds): array
    {
        $unique = array_values(array_unique($clusterIds));
        sort($unique);

        if ($unique === []) {
            return [];
        }

        $records = JobClusterRecord::query()
            ->whereIn('id', $unique)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $result = [];

        foreach ($records as $record) {
            $result[$record->id] = $this->summary($record);
        }

        return $result;
    }

    public function memberListingIds(string $clusterId): array
    {
        $ids = JobClusterMemberRecord::query()
            ->where('cluster_id', $clusterId)
            ->whereNull('removed_at')
            ->orderBy('source_listing_id')
            ->pluck('source_listing_id');

        return array_values(array_map(static fn (mixed $id): string => (string) $id, $ids->all()));
    }

    public function representativeListingIds(array $clusterIds): array
    {
        $ids = [];

        foreach (JobClusterRecord::query()->whereIn('id', $clusterIds)->get(['id', 'representative_listing_id']) as $record) {
            $ids[$record->id] = (string) $record->representative_listing_id;
        }

        return $ids;
    }

    public function memberListingIdsByCluster(array $clusterIds): array
    {
        $members = [];

        foreach (JobClusterMemberRecord::query()
            ->whereIn('cluster_id', $clusterIds)
            ->whereNull('removed_at')
            ->orderBy('source_listing_id')
            ->get(['cluster_id', 'source_listing_id']) as $record) {
            $members[$record->cluster_id][] = $record->source_listing_id;
        }

        return $members;
    }

    public function currentMembers(string $clusterId): array
    {
        $records = JobClusterMemberRecord::query()
            ->where('cluster_id', $clusterId)
            ->whereNull('removed_at')
            ->orderBy('source_listing_id')
            ->get();

        $members = [];

        foreach ($records as $record) {
            $members[] = new ClusterMemberSummary(
                listingId: $record->source_listing_id,
                decisionType: $record->decision_type,
                ruleVersion: $record->rule_version,
                similarityScore: $record->similarity_score,
                evidence: $record->evidence,
                addedAt: $record->added_at->toDateTimeImmutable(),
            );
        }

        return $members;
    }

    public function wasListingInCluster(string $listingId, string $clusterId): bool
    {
        return JobClusterMemberRecord::query()
            ->where('cluster_id', $clusterId)
            ->where('source_listing_id', $listingId)
            ->whereNotNull('removed_at')
            ->exists();
    }

    public function update(string $clusterId, string $representativeListingId, ClusterStatus $status, DateTimeImmutable $lastActiveAt, DateTimeImmutable $at): void
    {
        JobClusterRecord::query()->whereKey($clusterId)->update([
            'representative_listing_id' => $representativeListingId,
            'status' => $status->value,
            'last_active_at' => $lastActiveAt->format('Y-m-d H:i:sP'),
            'updated_at' => $at->format('Y-m-d H:i:sP'),
        ]);
    }

    public function updateMergedState(
        string $clusterId,
        string $representativeListingId,
        ClusterStatus $status,
        DateTimeImmutable $firstSeenAt,
        DateTimeImmutable $lastActiveAt,
        DateTimeImmutable $at,
    ): void {
        JobClusterRecord::query()->whereKey($clusterId)->update([
            'representative_listing_id' => $representativeListingId,
            'status' => $status->value,
            'first_seen_at' => $firstSeenAt->format('Y-m-d H:i:sP'),
            'last_active_at' => $lastActiveAt->format('Y-m-d H:i:sP'),
            'updated_at' => $at->format('Y-m-d H:i:sP'),
        ]);
    }

    public function moveMembers(
        string $fromClusterId,
        string $toClusterId,
        DecisionType $decisionType,
        string $ruleVersion,
        ?int $similarityScore,
        array $evidence,
        DateTimeImmutable $at,
    ): array {
        $listingIds = $this->memberListingIds($fromClusterId);

        if ($listingIds === []) {
            return [];
        }

        $timestamp = $at->format('Y-m-d H:i:sP');
        $encodedEvidence = json_encode($evidence, JSON_THROW_ON_ERROR);

        DB::table('job_cluster_members')
            ->where('cluster_id', $fromClusterId)
            ->whereNull('removed_at')
            ->update(['removed_at' => $timestamp]);

        $rows = [];

        foreach ($listingIds as $listingId) {
            $rows[] = [
                'id' => (string) Str::uuid7(),
                'cluster_id' => $toClusterId,
                'source_listing_id' => $listingId,
                'decision_type' => $decisionType->value,
                'rule_version' => $ruleVersion,
                'similarity_score' => $similarityScore,
                'evidence' => $encodedEvidence,
                'added_at' => $timestamp,
                'removed_at' => null,
            ];
        }

        DB::table('job_cluster_members')->insert($rows);

        return $listingIds;
    }

    public function moveListingToNewCluster(string $listingId, string $fromClusterId, NewCluster $newCluster): void
    {
        $timestamp = $newCluster->at->format('Y-m-d H:i:sP');

        DB::table('job_cluster_members')
            ->where('cluster_id', $fromClusterId)
            ->where('source_listing_id', $listingId)
            ->whereNull('removed_at')
            ->update(['removed_at' => $timestamp]);

        DB::table('job_clusters')->insert([
            'id' => $newCluster->clusterId,
            'representative_listing_id' => $newCluster->listingId,
            'status' => $newCluster->status->value,
            'first_seen_at' => $newCluster->firstSeenAt->format('Y-m-d H:i:sP'),
            'last_active_at' => $newCluster->lastActiveAt->format('Y-m-d H:i:sP'),
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        DB::table('job_cluster_members')->insert([
            'id' => (string) Str::uuid7(),
            'cluster_id' => $newCluster->clusterId,
            'source_listing_id' => $listingId,
            'decision_type' => $newCluster->decisionType->value,
            'rule_version' => $newCluster->ruleVersion,
            'similarity_score' => null,
            'evidence' => json_encode($newCluster->evidence, JSON_THROW_ON_ERROR),
            'added_at' => $timestamp,
            'removed_at' => null,
        ]);
    }

    public function closeAsMerged(string $absorbedClusterId, string $survivorClusterId, DateTimeImmutable $at): void
    {
        $timestamp = $at->format('Y-m-d H:i:sP');

        JobClusterRecord::query()->whereKey($absorbedClusterId)->update([
            'status' => ClusterStatus::Closed->value,
            'merged_into_cluster_id' => $survivorClusterId,
            'merged_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    public function clusterIdChunks(int $size): iterable
    {
        $chunk = [];

        foreach (DB::table('job_clusters')->select('id')->lazyById($size, 'id') as $row) {
            $chunk[] = (string) $row->id;

            if (count($chunk) === $size) {
                yield $chunk;
                $chunk = [];
            }
        }

        if ($chunk !== []) {
            yield $chunk;
        }
    }

    public function unclusteredListingIdChunks(int $size): iterable
    {
        $query = DB::table('source_listings')
            ->whereNotExists(static function ($member): void {
                $member->selectRaw('1')
                    ->from('job_cluster_members')
                    ->whereColumn('job_cluster_members.source_listing_id', 'source_listings.id')
                    ->whereNull('job_cluster_members.removed_at');
            });

        $chunk = [];

        foreach ($query->select('source_listings.id')->lazyById($size, 'source_listings.id', 'id') as $row) {
            $chunk[] = (string) $row->id;

            if (count($chunk) === $size) {
                yield $chunk;
                $chunk = [];
            }
        }

        if ($chunk !== []) {
            yield $chunk;
        }
    }

    public function clusterIdsOfListings(array $listingIds): array
    {
        if ($listingIds === []) {
            return [];
        }

        $rows = JobClusterMemberRecord::query()
            ->whereIn('source_listing_id', $listingIds)
            ->whereNull('removed_at')
            ->get(['source_listing_id', 'cluster_id']);

        $map = [];

        foreach ($rows as $row) {
            $map[(string) $row->source_listing_id] = (string) $row->cluster_id;
        }

        return $map;
    }

    public function clusterCounts(): array
    {
        $row = DB::table('job_clusters')
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw("COUNT(*) FILTER (WHERE status = 'active') AS active")
            ->selectRaw('COUNT(*) FILTER (WHERE merged_into_cluster_id IS NOT NULL) AS merged')
            ->first();

        $multiRow = DB::selectOne(
            'SELECT COUNT(*)::int AS cnt FROM (SELECT 1 FROM job_cluster_members WHERE removed_at IS NULL GROUP BY cluster_id HAVING COUNT(*) > 1) AS multi'
        );

        return [
            'total' => $row === null ? 0 : (int) $row->total,
            'active' => $row === null ? 0 : (int) $row->active,
            'merged' => $row === null ? 0 : (int) $row->merged,
            'multi_member' => $multiRow === null ? 0 : (int) $multiRow->cnt,
        ];
    }

    private function summary(JobClusterRecord $record): ClusterSummary
    {
        return new ClusterSummary(
            id: $record->id,
            representativeListingId: $record->representative_listing_id,
            status: $record->status,
            firstSeenAt: $record->first_seen_at->toDateTimeImmutable(),
            lastActiveAt: $record->last_active_at->toDateTimeImmutable(),
            mergedIntoClusterId: $record->merged_into_cluster_id,
            mergedAt: $record->merged_at?->toDateTimeImmutable(),
        );
    }
}
